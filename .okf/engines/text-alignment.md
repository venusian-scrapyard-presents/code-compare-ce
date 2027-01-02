---
type: Module
title: Text alignment, differences inside a line, and a comparison
description: The second part of App\Text — the four ways of aligning the lines of two files into rows, closeness, the differences inside one row, and a comparison as the rows of two documents — how a caller uses it, what was measured, and the decisions behind it.
tags: [codecompare, engine, text-compare, alignment]
status: draft
generated: { by: claude/fable-5.2, at: 2026-12-26T00:00:00Z }
sources:
  - id: code
    resource: ../../app/Text
    title: App\Text and App\Text\Alignment
  - id: tests
    resource: ../../tests/Unit/Text
    title: Unit tests of the engine
  - id: fixtures
    resource: ../../tests/Fixtures
    title: Alignments (rows as text, seeded files) and SourceFiles (source files to edit)
  - id: design
    resource: /design/application.md
    title: CodeCompare 0.12.0 application design
---

# What it is

Plain PHP that puts the lines of two [documents](text-documents.md) into rows, says what differs inside one row, and holds the rows as a comparison. It starts no worker, touches no event loop and knows no window. Typing, copying across and re-aligning a range are in [text editing](text-editing.md).[^code]

# The classes

In `App\Text\Alignment`:

| Class | For |
|---|---|
| `Aligner` | The one interface: `align(Input)` gives the blocks of an alignment as a generator |
| `AlignmentMode` | `STANDARD`, `PATIENCE`, `MYERS`, `UNALIGNED`, and the aligner of each |
| `Standard`, `Patience`, `Myers`, `Unaligned` | One class for each mode |
| `Input`, `Lines`, `KeyNumbers` | The two files as an aligner sees them: for every line the number of its key text, its weight, whether it is important, its length. They are worked out as far as an aligner has asked with `reach()`; `from()` begins anew with the lines that are left |
| `Block`, `BlockKind` | A stretch of rows of one kind: pairs, left lines only, right lines only |
| `Tuning` | Every number the alignment rules use, as readonly values with their defaults |
| `FastPath` | The walk from the top that all modes but Myers start with |
| `Windows` | Standard's windows: the search for runs, the anchors, the lines one side has left |
| `Run`, `AnchorChoice` | A diagonal run of matching lines; the choice of anchors with its keep, trim and discard rules |
| `GapFiller` | Needleman–Wunsch between anchors |
| `Closeness` | The score of two lines on one row |
| `PatienceFallback` | What patience does with a region that has no line occurring once on each side |
| `ShortestEdit` | Myers' O(ND) difference in linear space, over any two lists of numbers |

In `App\Text`:

| Class | For |
|---|---|
| `Settings` | Now also the alignment mode, the skew tolerance, closeness matching and never aligning differences |
| `RowRuns` | The rows as runs: rows that go on from each other with the same result are one, however many |
| `Comparison`, `Row`, `ComparisonResult`, `Side` | The rows of two documents, each with its line numbers and result; sections, the overall result, the strongest result of a range |
| `Inline`, `Segment`, `Difference` | The differences inside one row, by character |

# Using it

```php
$settings = new Settings(alignment: AlignmentMode::STANDARD, skewTolerance: 2_000);

$comparison = Comparison::of($left, $right, $settings);   // two Documents, to the end

$comparison = new Comparison($left, $right, $settings);   // or a block of rows at a time
foreach ($comparison->build() as $rowsSoFar) {
    // show them; leave the loop to stop the work
}

$row = $comparison->row(12);                 // ->left, ->right: line numbers, null for a gap
$row->result;                                // LineResult, as LineComparer found it
$row->state();                               // RowState
$comparison->rows(100, 40);                  // a stretch of rows
$comparison->sections();                     // difference sections, unimportant ones included
$comparison->sections(ignoringUnimportant: true);
$comparison->result();                       // SAME, UNIMPORTANT_DIFFERENCES, IMPORTANT_DIFFERENCES
$comparison->strongest(200, 16);             // for a thumbnail pixel that covers rows 200 to 215
$comparison->strongest(200, 16, Side::LEFT); // counting only rows with a left line

$segments = new Inline($settings)->segments(   // on demand, for one row
    is_null($row->left) ? null : $left->line($row->left),
    is_null($row->right) ? null : $right->line($row->right),
);
```

- An aligner can be used without a comparison: `$mode->aligner()->align(Input::of($left, $right, $settings))`, or `Input::ofTexts()` for lists of line texts. The blocks, read in order, hold every line of each side exactly once and in its file's order.
- Standard, patience and unaligned hand each block over as it is decided. Myers hands nothing over until its edit script is whole.
- A row keeps the result itself. `$row->result->under($settings)` gives it as shown when unimportant differences are ignored, so the switch needs no new comparison. The alignment does not depend on that switch.
- `runs()` gives the rows as runs. Whoever goes over all rows goes over these, and `rows()` makes an object for each of a stretch.
- `replace($from, $count, $rows)` puts other rows in the place of a stretch, and `shift()` renumbers the lines of the rows below one. [Editing](text-editing.md) is built on these two.
- `Comparison::fromRuns($left, $right, $settings, $rows)` makes a comparison from the rows a worker found for the same two documents, and `grow()` adds rows below. `fromBlocks()` makes one from blocks, and compares the lines itself.
- `document($side)`, `rowOf($side, $line)`, `lineFrom($side, $row)` and `sectionAt($row)` answer what editing and the view ask: a side's document, the row a line stands on, the first line at or below a row, and the run of differing rows around a row.
- A segment has a stretch on each side, as byte positions in the line's text, an outcome (`SAME`, `UNIMPORTANT`, `IMPORTANT`) and the class of its characters on each side. A stretch with nothing opposite stands against an empty stretch at the place it would go in. The last segment stands for the two line endings.

# How each mode works

- **The lines both files begin with** are paired without a look at each, a block of 128 at a time, as every mode would.
- **The walk from the top** pairs matching lines while both files are read in step. An unimportant line facing an important one waits and its side moves on; two unimportant lines are paired only if they match and nothing waits. When two important lines match while lines wait, the waiting lines are a closed region for the mode's own way of aligning. Two important lines that do not match end the walk, and so does an unimportant line with no counterpart when orphans are always important. Everything not yet paired then goes to the mode.
- **Standard** takes a window of at most the skew tolerance on each side, finds the runs of matching lines in it, chooses anchors, fills between them with the gap filler, and starts the next window after the last anchor. A window without an anchor is filled whole. When one side has no lines left, the other side's come in blocks of up to 200.
  Neither the walk nor the windows look back. After 400,000 lines a side (`Tuning::$linesAtATime`) the tables are let go of, and the rest is aligned as two files of its own, which gives the same rows.
- **Patience** pairs the matching lines at both ends of a region, anchors on the lines that occur once on each side and match, keeps the longest sequence of them that rises on both sides, and does the same between each two anchors. A region without such a line goes to `PatienceFallback`.
- **Myers** runs `ShortestEdit` over the numbers of all lines, with no walk first. Lines removed and added in one place make a changed block: pairs from the top, then orphans; with differences never aligned, the removed lines and then the added ones.
- **Unaligned** is the walk, then Standard with a window of one line and closeness off. That pairs line for line from where the walk ended.

# What was measured

On the development Mac on 2026-12-26, PHP 8.4 without a JIT.[^tests]

| Case | Standard | Patience | Myers | Unaligned |
|---|---|---|---|---|
| 20,000 lines, 200 single lines changed, in a file of look-alike methods | 0.27 s | 0.01 s | 0.03 s | 0.05 s |
| 20,000 lines with 70 edits, insertions and deletions | 0.06 s | 0.01 s | 0.01 s | |
| 2,000 lines against 2,000 with nothing in common | 2.8 s | 2.7 s | 0.9 s | |
| 20,000 lines against 20,000 with nothing in common | 28 s, 24 MB | | 97 s | |

On 2027-01-01, two files that differ in one line of every 5,000, in the standard mode, in a worker:

| Lines a side | Size a side | First rows | All rows | Memory | Answer |
|---|---|---|---|---|---|
| 500,000 | 26 MB | 0.3 s | 2.3 s | 158 MB | 0.3 MB |
| 3,000,000 | 161 MB | 1.3 s | 11 s | 160 MB | 2 MB |
| 10,000,000 | 539 MB | 4.5 s | 38 s | | |

Two files of 500,000 lines that are all the same but for a hundred take 11 s. With 500,000 empty lines half was done after 45 s. Myers and patience look at all lines at once, so their memory grows with the files. When most of what a worker may have is used, `Lines::requireRoom()` throws `ReadFailed`, since running out would end the worker without a word. Patience also asks it before it makes its own lists. With the worker's 2 GB, two files of 3,000,000 lines that differ in one of every 5,000 are aligned by patience in 16 s and by Myers in 12 s. Of two files of 1,000,000 lines, patience takes 20 s when every second line differs, and Myers was not done after 55 s when one in 50 did.

- Working out the per-line values of both files of 20,000 lines takes 0.04 s. A whole `Comparison::of()` of the second case takes 0.15 s.
- With nothing in common, Standard fills one window of 2,000 by 2,000 lines after another: four million cells each, 2.8 s a window. Of that, 0.5 s is the table and the rest is closeness. A caller sees the rows of each window as it is done and can stop between windows.
- With closeness off the same window takes 0.5 s.
- Myers' cost grows with the number of lines times the number of differences, so two long files with nothing in common are its worst case, and it cannot be stopped part way because it hands nothing over until it has finished.
- The differences inside an ordinary changed row take 0.16 ms. Two unrelated lines of 500 characters take 65 ms, and two unrelated lines of 4,096 characters, the most `Inline` looks at by default, take 4 s. Two lines of 4,096 characters with 20 changed take 9 ms. A view that draws less of a long line should pass that as the limit.

What keeps this from being slower, none of which can change a result:

- Key texts are numbered once, by looking the text itself up; everything after compares numbers.
- Each line's weight, importance and length are worked out once, and the weight of a run is a subtraction of two running totals.
- The search of a window looks up only every eighth left line, in a list of the right lines near the window with the same key text. A run needs eight lines to score more than 500 at a weight of at most 70, so every candidate run takes in one of those lines. The spacing is worked out from the heaviest a line can be.
- The search stops looking lines up once it holds a run that is good enough and that starts nearer the top corner than any run in the lines not yet looked up could.
- Closeness works out a region's lines once: each line becomes a string with one place for each occurrence of each byte, so the bytes two lines share are the marks two strings have in common. When a line repeats a byte so often that the strings would pass 2,048 places, keys in an array are used instead. The two give the same count, and a test holds them against each other.
- Where the lengths of two lines alone put their closeness at −40, the shared bytes are not counted.
- The gap filler keeps two rows of totals and one byte for each cell.

Matching lines at both ends of a region are not stripped before it is filled: two matching empty lines score −10, so pairing them is not always part of the best total, and stripping could change a result.

# Decisions

| Decision | Reason |
|---|---|
| A search "outward from the top corner" meets runs by the distance of their start from the corner, both sides added; among equals the earlier start on the right comes first | It is the plain reading of "nearer", and the tie follows the tie order of the anchors |
| A run is good enough by its score inside the window. It is then carried on to the end of the region, not of the window | "Extended as far as it matches" |
| When the search ends at a good-enough run, the anchors of the window are that run and those chosen among the runs met before it that lie before it. The next window starts after it | Runs after it belong to the next window, which sees more of them |
| A run "touches the far edge" when it ends on the last line of the window on either side while both sides go on beyond the window. It is shortened by its last pair, is ranked by what it keeps, and stays a candidate | One pair is the least that lets the next window start on the run and see how it goes on. Dropping a run of eight lines for losing one would throw away an anchor that the rules gave |
| A window that does not reach the end of both sides, and has anchors, ends at its last anchor; the next window starts there. A window that reaches the end is filled to the end | "So that the next window can decide there" |
| A window without an anchor is filled whole even when the files go on, and the next window starts after it | An insertion longer than the skew tolerance therefore loses the alignment, which a test shows |
| A weaker run is cut back to its part that lies before the chosen run on both sides, or to its part that lies after it. A run with a part on each side crosses the chosen run; one with neither lies inside it | It makes "overlaps only at its head or tail", "crosses" and "inside" exact for any two diagonal runs |
| A run that is cut back is dropped at a score of 500 or less | "Dropped below 500" beside "500 or less is not an anchor": one threshold |
| Between anchors the best total is found from the end of the region backwards and the rows are read from the top, taking a pair first, then the left line alone, then the right | It is the direction in which the tie order gives all three rows of the three-line example, and puts deleted lines before added ones |
| The one-sided lines of a gap between anchors are one block; only the lines left when a side runs out come in blocks of 200 | The 200 is given for that case |
| "Total length" in the closeness of a line and an empty line is the number of bytes that count of the other line | It gives the −13 of the test vector |
| "Less 1 if the raw lengths differ" counts characters | A character is a code point throughout `App\Text`; bytes would tell `K` from the Kelvin sign where case is ignored |
| Unaligned is Standard with a window of one line and closeness off, so with differences never aligned its lines that do not match get rows of their own | One rule for never aligning in every mode |
| Patience's "repeated lines on the left" are the left lines of the region whose key text another left line of the region has | The plain reading |
| Never aligning decides patience's fallback before closeness does | The setting turns closeness off |
| Patience finds its longest rising sequence by patience sorting with a binary search | The published method; the result is the same |
| Myers trims what the two files share at both ends of every stretch it divides, then meets in the middle | The published linear-space form. A shortest edit is not unique; this one is fixed by the method, and a test holds its length against the longest common subsequence |
| A file with no lines at all aligns to orphans only. A `Document` always has a line, so an empty file is one empty line, which pairs with an empty line of the other file | The closeness of two empty lines is −10 against −40 for both alone |
| Inside a changed row, the unimportant characters stepped over between two pairs of important characters are matched among themselves, whether the row differs importantly or not | Otherwise the indentation two changed lines share would be marked as different |
| Characters match inside a row when they are equal, or equal after folding where letter case does not count. A matched pair is the same when the characters are equal, and an unimportant difference otherwise | Unimportant characters that differ other than by case are therefore never a pair |
| Smoothing looks at the outcomes before smoothing, once. A character takes its neighbors' difference when both neighbors are in its span and carry one and the same stronger difference; its partner takes it too | "Whose two neighbors in the same token carry the same difference". A token is a span of `Importance` |
| Characters with nothing opposite make segments of their own, each against an empty stretch, the left ones of a place before the right ones | A replaced word is then a removed stretch and an added stretch, each with its insertion point |
| The line-ending segment of an orphan row is never a difference | There is no second ending to differ from |
| An orphan row's characters are marked by their own importance whatever the row's result is | The rule for orphan rows names no setting |
| `Inline` works on `Line::start()` of each line, 4,096 bytes unless told otherwise | The design limits what is compared of a very long line; the row's result is still decided on whole lines |
| `strongest()` gives a `LineResult`, optionally over the rows that have a line on one side | The thumbnail asks for important, then unimportant, then none, and an orphan marks only its own side's column |
| `sections()` takes the choice as an argument | Both counts come from one comparison |
| A skew tolerance outside 1 to 30,000 is refused. Steps of 50 are for the control that sets it | The range belongs to the setting, the steps to the control |
| The numbers are readonly values of `Tuning`, which `Input` carries | No class constants; one place to read them all |

Unaligned walks from the top first, similarity counts bytes regardless of order, a single changed line shares a row with whatever replaced it, run weights come from the left file, and differences inside a line are by character.

# Tests

`tests/Unit/Text/Alignment`, `InlineTest`, `ComparisonTest` and `SettingsTest`.[^tests]

- The closeness table and the three-line example, and what follows from the numbers.
- The thresholds: seven matching important lines are not an anchor and eight are; seventy-one do not stop the search and seventy-two do; the tie order; keep, trim and discard; blocks of 200; patience's limits of 1,000 and 5,000.
- The gap filler against every possible alignment of small regions, tie order included; the window search was held against a search of every cell while it was written.
- Properties over files made from a seed: every line once and in order, identical files, a file against no lines, never aligning, and mirror images where the rules are the same from both sides. Symmetry is not asserted where scores come from the left or ties are broken by side.
- Pairs of a realistic source file: a line edited, lines inserted, a method added, deleted and moved, blank lines added and removed, indentation changed, and a file of 5,206 lines with changes far apart.[^fixtures]
- Two files of 2,000 lines with nothing in common, and a file of 20,000 lines with one line in a hundred changed, in every mode. They assert the rows, not the time.

[^code]: App\Text and App\Text\Alignment
[^tests]: Unit tests of the engine
[^fixtures]: Alignments (rows as text, seeded files) and SourceFiles (source files to edit)
