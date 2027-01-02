---
type: Module
title: Text view
description: The two-pane text comparison on a canvas — how it is drawn, how files are read off the main thread, what the pointer, the keys and the commands do, what an edit has to tell the tab, and the decisions behind it.
tags: [codecompare, text-view, drawing, canvas, commands, workers, selection]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: component
    resource: ../../resources/components/text-view.sharp.php
    title: The TextView component
  - id: viewing
    resource: ../../app/Text/Viewing
    title: App\Text\Viewing
  - id: drawing
    resource: ../../app/Drawing
    title: App\Drawing
  - id: workspace
    resource: ../../app/Workspace
    title: TextComparison, TextBrowser, TextReader and TextStatus
  - id: commands
    resource: ../../app/Commands/TextCommands.php
    title: The text commands
  - id: tests
    resource: ../../tests/Unit/Text/Viewing
    title: Unit tests; also in tests/Unit/Drawing, tests/Feature/Workspace, tests/Feature/Commands, tests/Feature/TextViewTest.php and tests/Feature/TextComparisonTest.php
  - id: sketch
    resource: ../../app/Runner/Sketches/TextView.php
    title: The text-view sketch
---

# Using it

```
<TextView :key="$tab->id" :tab="$tab" />
```

`$tab` is a workspace tab that holds a text comparison. The component keeps only what the pointer is doing, the blinking of the caret and where a scrolling thumbnail is. The texts, the rows that are shown, the caret, the selection, the scroll position, the splitter and the notice are the tab's.[^component]

What changes the texts, saves them and asks about unsaved ones is in [editing in the text view](text-editing-view.md). Searching and the rules of the comparison are in [find, go to line and rules](find-and-rules.md).

# The parts

| Class | For |
|---|---|
| `Text\Viewing\VisibleRows`, `VisibleStretch`, `RowPlace` | The rows a filter shows, the bars for hidden ones, and what is at a height. Heights are counted in rows |
| `Text\Viewing\Differences`, `Marks` | Sections and pieces to move between; what is marked inside a row, kept once worked out |
| `Text\Viewing\Selection` | The caret and what is selected with it: characters, or whole rows in groups |
| `Text\Viewing\Ruler`, `Stretch`, `StretchKind` | Where the characters of a line stand, in columns or in points: tabs, wide characters, control characters |
| `Text\Saving\OpenedPair` | What a worker answers with: the pair, or why a side could not be read |
| `Workspace\TextComparison`, `TextDisplay` | The tab's content; how it is shown apart from what the session remembers |
| `Workspace\TextReader`, `TextWork` | Has workers read and align what shown tabs ask for |
| `Workspace\TextBrowser`, `TextUnit` | What a press, a drag, a key or a drop does |
| `Workspace\TextStatus`, `TextFileInfo` | The texts below both sides and under each; what is said of a side's file above it |
| `Drawing\TextLayout`, `TextPlace`, `TextPart` | Where everything is, and what is at a point |
| `Drawing\TextScene`, `TextRowLook`, `TextCellLook`, `Bracket`, `TextPainter`, `LinePainter` | What is shown at one moment, and drawing it; drawing the lines of compared text |
| `Drawing\ThumbnailLayout`, `ThumbnailScene`, `ThumbnailPainter` | The same for the thumbnail, a canvas of its own |
| `Commands\TextCommands` | The commands, and which are in each context menu |

A change reaches the screen as in the [folder view](folder-view.md): something calls `Workspace::touch()`, the component hears it, and its three sheets, the text, the thumbnail and the line details, draw on the loop's next turn, only the rows that differ unless something was scrolled.

# Reading

`TextReader::follow($tab)` answers a tab from then on, until it closes. Whoever wants something done calls `$text->ask(TextWork::READ)` or `ask(TextWork::RECOMPARE)` and `touch()`. `$text->doing` says what runs, and the strip at the bottom shows it.[^workspace]

- **Rows are shown while the others are still being found.** `Gigs\RowsOnTheWay` is a channel the worker tells of rows on, at most every 0.2 s, and the reader looks there ten times a second. The texts are in a comparison that grows, which can be scrolled and searched; what would edit it waits. The caret goes to the first difference when it comes, unless the user has gone somewhere. Short files are done before anything is told.
- **Closing the tab closes the channel**, and the worker stops the next time it has something to tell (`NobodyWaits`).
- The Myers and patience modes find their rows only once all lines are looked at, so there is less to show early.
- One gig reads and compares both files (`App\Gigs\ReadPair`), one aligns the texts as they are (`AlignText`), one reads a single side again (`ReloadSide`), on the framework's pool of worker threads.
- An answer is put in place on the loop's next turn, and dropped when the tab has closed or shows other files. When the text was changed meanwhile it is dropped with a notice.
- A side with no file is compared as an empty text, so a file in one folder only opens as lines on one side. The other is [a new file](text-editing-view.md) (`TextComparison::isNew()`).
- A comparison opened with [recovered text](recovery.md) is read by a gig of its own (`RecoverPair`).
- A file that cannot be read leaves both panes empty. Its pane says why, and the strip says it in full.
- Damaged bytes and a binary file are told in the notice. Both are shown as text; the first also says "Read-only" in the status bar.

# What an edit tells the tab

- `$text->editing` is the `EditableComparison`. `$text->selection->position($comparison)` is the caret as the editing commands take it, `ends()` the two ends of the selection, `rows($text->rows)` the shown rows it touches.
- After a command changed text or rows and the caret was placed, `$text->edited($rowsBefore)` works out the shown rows and sections anew, keeps what is known of rows that did not change, and leaves opened bars open. `replaced()` does so after a reload, with nothing kept.
- `viewpoint()` is the caret, the selection and the scroll position to attach to an undo step, and `returnTo()` goes back to one.
- In the gutter the copy button has the 14 points the bracket is in, and the change bar 4. The edit state has 3 points in the thumbnail, from 7 on.

# Commands

All belong to text tabs.[^commands]

| Menu | Commands |
|---|---|
| Edit | Select All Lines (Primary+A), Select Section (Primary+D), Full Edit (Alt+Enter) |
| View | Show All, Show Differences, Show Same (Primary+1, 2, 3), Show Context, Ignore Unimportant Differences, Visible Whitespace, Line Numbers, Thumbnail, Line Details |
| Actions | Next and Previous Difference Section (Alt+Down, Alt+Up), Next and Previous Difference (Ctrl+Alt+Down, Ctrl+Alt+Up), Go Left, Go Right (Ctrl+Shift+Left, Right), Go Next, Go Prev (F6, Shift+F6). Reload Files, Recompare Files and Swap Sides are with the commands that [change text](text-editing-view.md) |
| Search | Find, Replace, Go to Line: see [find, go to line and rules](find-and-rules.md) |
| Context menus only | Expand and Collapse Filtered Gap, Show Filtered Line Counts; Allow Scrolling, Hide Thumbnail |

A `Command` with no group is in no menu of the bar. `CommandMenus::contextMenu($title, $ids)` makes a context menu of commands, check marks included. A shortcut may be used by commands of two kinds of tab, which are never in the bar together.

# Long lines

- A line is laid out and can be scrolled to for 4,096 bytes. A mark follows, and after it stands the real end of the line.
- Working out what differs inside a row grows with the square of what differs. `Differences` looks into the first 500 bytes of a differing stretch and marks the rest of the stretch whole.
- A drawing works out new marks for 30 ms at the most. Rows that are still without them show their background, and get their marks in the next turns.

# Decisions

| Decision | Reason |
|---|---|
| One canvas has both panes, and one vertical scroll bar is at the right edge | Nothing to keep in step |
| A horizontal scroll bar is under each pane, and both move both panes | "Each pane has its own scrollbars", and the first column is shared |
| Lines on one side only have the two difference colors, not colors of their own | The colors are entries of their own in `config/colors.php` |
| The bracket is in the button column, at its inner edge | "Beside the buttons", with room left for one |
| When files open, the caret goes to the first difference and nothing is selected | A selection would change what a copy acts on |
| Next Difference Section leaves the section the caret is in; Previous goes to the start of the one before | "The first row of the next or previous section" |
| Next Difference counts differing characters that touch as one piece. A gap is one piece | "Differing piece of text" |
| Context rows are shown only with Show Differences, three on each side | A difference is then read with the lines around it |
| A bar with its counts says "31 lines" and has a triangle on both sides; a click anywhere on it opens or closes it | The count says how much is hidden, and the whole bar is the button |
| An opened bar stays where it is on screen. After any other change the caret's row does | The pointer is on the bar |
| Select All and Select Section select whole rows, also in character mode | "All visible lines", "all lines" |
| Home, End, Page Up and Page Down move the caret | As in the folder view |
| Up on the first row and Down on the last leave the caret where it is across | There is no row to go to |
| While full edit is off, clicks and arrows select lines, and no caret is drawn | It is the row that counts |
| Selected rows are colored on the active side only | Select All is "of the current side" |
| Columns in the status bar count a tab to its next stop | They are what is seen |
| The status bar reads "2 difference section(s)", then what the caret's row is, "Insert" and "Load time: 0.11 seconds", and the caret's place is under each side | Ignoring unimportant ones can split a section, and then there are more |
| Line numbers are off to begin with, and the details of the caret's row are shown | Both are in the View menu, where they can be changed |
| Context, whitespace, line numbers, the thumbnail and the splitter are the tab's and not stored | The session's settings have the filter and the [comparison rules](find-and-rules.md) |

# What was measured

On the development Mac on 2026-12-26, in the sketch's window, with 20,000 lines on each side and 416 sections. The workers were processes then; they are threads now, which start much sooner:

| Case | Time |
|---|---|
| From the start of the sketch to the text on screen, most of it starting the first worker | 2.5 s |
| Reading and comparing, in the worker | 0.11 s |
| The longest turn of the loop meanwhile | 55 ms and 66 ms in two runs, 138 ms in a third. Reading the worker's answer of 7 MB takes 48 ms by itself |
| One frame while scrolling, 1134 by 656 points at scale 1 | 28 ms, 95 % under 35 ms |
| The same, 1654 by 783 points | 33 ms, 95 % under 36 ms |
| The thumbnail with it | 3 ms |

On 2027-01-01, with the app's own services and no window, opening and then editing files that differ in one line of every 5,000:

| Lines a side | Size a side | First rows | All | The longest the loop was held up | Memory of the app | A key typed | Save |
|---|---|---|---|---|---|---|---|
| 250,000 | 13 MB | 0.3 s | 1.2 s | 27 ms | 28 MB | 2 ms | 19 ms |
| 3,000,000 | 161 MB | 1.3 s | 11 s | 27 ms | 46 MB | 1 ms | 87 ms |
| 10,000,000 | 539 MB | 4.5 s | 38 s | 50 ms | 101 MB | 2 ms | 0.4 s |

Select All takes 0.2 s on 3,000,000 rows and 0.9 s on 10,000,000. In the packaged app's window the files of 161 MB could be read and scrolled while they were still being aligned.

The app's own part of a frame, scene and commands, is 1.4 ms. The rest is the painting library's, about 5 ms for an empty frame and 5 µs for each letter. It does not depend on the length of the files.

# What it waits on

- **Moving pixels while scrolling.** A drawing surface has no such command, so the whole text is painted for each step.
- **The beep** with "no more differences", and **each row as text for assistive technology**: Topside has neither.
- **The list of recent paths** in the path bar: nothing stores recent files.

[^component]: The TextView component
[^workspace]: TextComparison, TextBrowser, TextReader and TextStatus
[^commands]: The text commands
