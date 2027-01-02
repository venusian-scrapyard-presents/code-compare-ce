---
type: Module
title: Text editing, merging and saving
description: App\Text\Editing and App\Text\Saving — typing, deleting, copying across, undo, aligning again and saving on a comparison of two files, as one object the text view holds; how it is used from a keystroke to a save, how an alignment crosses to a worker, what was measured, and the decisions behind it.
tags: [codecompare, engine, text-editing, merge, saving]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: code
    resource: ../../app/Text/Editing
    title: App\Text\Editing
  - id: saving
    resource: ../../app/Text/Saving
    title: App\Text\Saving
  - id: tests
    resource: ../../tests/Unit/Text/Editing
    title: Unit tests of editing, with those of saving beside them
  - id: fixtures
    resource: ../../tests/Fixtures/EditedPairs.php
    title: EditedPairs (comparisons written and read as pictures of rows)
  - id: design
    resource: /design/application.md
    title: CodeCompare 0.12.0 application design
---

# What it is

Plain PHP on top of [documents](text-documents.md) and [comparisons](text-alignment.md). `EditableComparison` holds two documents, their rows, one history and what has been saved. Every change of text or rows goes through it. It starts no worker, touches no event loop and knows no window.[^code]

# The classes

In `App\Text\Editing`:

| Class | For |
|---|---|
| `EditableComparison` | The object the text view holds. Every command, undo and redo, aligning again, saving |
| `Position` | A place on one side: `inLine($line, $offset)` or `onGap($row)` |
| `EditingAids` | Auto indent, backspace that unindents, tab as spaces, the tab stop; and measuring indentation |
| `EditState` | Unchanged, edited, or edited and saved: what the change bar shows for a line |
| `StepName` | The names of undo steps. The value is the menu's text |
| `LineEdits` | What typing and deleting do to lines and rows |
| `CopyAcross` | What copying rows to the other side does |
| `Draft` | A stretch of rows being edited, and the change it comes to |
| `Change`, `LineChange` | One stretch of rows and lines before and after. Applied and reverted as one operation |
| `Rewriting` | Other text for any number of lines anywhere, made and reverted in one pass over the texts |
| `Undoable` | What a step is made of: a `Change` or a `Rewriting` |
| `Insertion` | The change of putting text in, and where the text then stands |
| `Step`, `History` | One undo step; the steps of both sides in order, and which of them merge |
| `LineMarks` | Which lines were edited, and which of those are in the file. It knows the lines edits put in and took out, and no others |
| `EditedSide` | One side's file, revision, marks, and whether it can be edited |
| `Words` | Words, symbols and characters for the word commands and for backspace |
| `PendingAlignment`, `FoundAlignment` | Lines to align again, and what was found. Plain data both |
| `PendingReload`, `FinishedReload` | One side to read from disk again, and that side as read with the pair's new alignment. Plain data both |

In `App\Text\Saving`:[^saving]

| Class | For |
|---|---|
| `PairSource` | Two paths, chosen encodings and settings. `read()` gives a `TextPair` |
| `TextPair` | Two files read and compared, ready to edit. Plain data |
| `TextFile`, `FileStamp`, `FileChange` | Where a side came from; its size and time then; none, changed or gone since |
| `FileWriter` | Puts bytes at a path by a temporary file and a rename, all at once or a piece at a time |
| `SaveOutcome`, `SaveFailed` | What came of a save, the two questions included; a path that cannot be written, or a backup that cannot be |
| `Backups` | Keeps a file as it was before a save replaced it: a folder for each file, with its newest few |

`App\Text` gained, for this: `Document::splice()` (a stretch of lines replaced, endings included), `rewrite()` (other text for lines anywhere) and `settled()`, `split()` made public, `useEncoding()` and an encoding for `toBytes()`; `Comparison::fromBlocks()`, `shift()`, `judge()`, `document()`, `rowOf()`, `lineFrom()` and `sectionAt()`; `RowRange`; `Row::line()`; `Line::equals()`; `Side::other()`; two more reasons in `ReadOnlyDocument`.

# From a keystroke to a save

```php
$pair = new PairSource($leftPath, $rightPath, $settings)->read();  // here or in a worker; throws ReadFailed
$editing = new EditableComparison($pair, new EditingAids(tabStop: 4));

// Draw from $editing->comparison. Read it anew each time: recompare and reload put another one there.
$row = $editing->comparison->row(12);
$line = $row->line(Side::LEFT);
$at = is_null($line) ? Position::onGap(12) : Position::inLine($line, $offset);

// A key was typed. $until is the other end of the selection, or left out.
$before = $view->caretAndScroll();
$caret = $editing->insert(Side::LEFT, $at, 'x', $until);   // where the caret goes now
$view->placeCaret($caret);
$editing->attach($before, $view->caretAndScroll());

$editing->endRun();                                        // the caret was moved by key or mouse

$editing->copy(Side::LEFT, $selectedVisibleRows);          // or [$caretRow]; true when something changed
$editing->copySection(Side::LEFT, $caretRow, $ignoringUnimportant);
$editing->deleteRows(Side::LEFT, $editing->comparison->sectionAt($caretRow)->rows());

$view->restore($editing->undo());                          // what was attached for before the step
$editing->undoName()?->value;                              // 'Copy to Side'

$editing->isModified(Side::RIGHT);                         // show the save button
$editing->editState(Side::RIGHT, $line);                   // the change bar
$editing->save(Side::RIGHT);                               // a SaveOutcome
```

- **When a command returns, every row it changed has been compared.** `sections()`, `result()` and `strongest()` are true at once. Repaint once.
- **A place on a gap** is given by its row, because a gap has no line. A row past the last is allowed and is typing past the end of the file. Everything a command gives back is a place in a line, except where it did nothing.
- **Commands that work on lines take rows**: `copy`, `deleteRows`, `cutRows`, `indent`, `unindent`, `textOfRows`. They may be in separate groups. Give only visible ones; what a filter hides is not known here.
- **Replacing** is `replace()` for one match, and `replaceAll($lines, $rewrite)` for lines of both sides in one step. Lines keep their rows. Where endings are mixed, a line that becomes empty goes the way of `indent()`, since the ending above it may change.
- **Copy to the clipboard** is `text()` or `textOfRows()`; ask before `cut()` or `cutRows()`.
- **After a copy across** the caret stays on the first copied row. If rows disappeared, that row number may now be another row, or one past the last.
- **`attach()`** goes with the last command. When that changed nothing there is no step, and it does nothing.
- **A binary file** is asked about by the view, from `$editing->comparison->left->isBinary`.

## Saving

| `save()` or `saveAs()` | The view |
|---|---|
| `SAVED` | Repaints the change bar and the title |
| `NOT_MODIFIED` | Does nothing |
| `CHANGED_ON_DISK`, `WRITE_PROTECTED` | Asks, then calls again with every question answered yes so far: `save($side, [SaveOutcome::CHANGED_ON_DISK])` |
| throws `SaveFailed` | Opens *Save File As* and calls `saveAs()` |
| throws `UnwritableText` | Shows the characters and the list of encodings, then `save($side, encoding: $chosen)` |
| throws `ReadOnlyDocument` | The file holds bytes that could not be read, and is never written |

- **Closing:** `unsavedSides()` lists the sides for the dialog.
- **When the tab becomes active:** `checkFile($side)` gives `NONE`, `CHANGED` or `GONE`. After `GONE` the side is modified and a save makes the file again. After `CHANGED`, reload that side alone, asking first if `isModified($side)`; the other side loses nothing.
- **Not editable:** `isReadOnly($side)` and `whyReadOnly($side)`. `allowEditing($side, false)` turns editing off.
- **A side with no file** has an empty path and can be edited. `placeAt($side, $path)` says where its file is to be, and `save()` makes it. Until then `source()` gives an empty path for it.
- **Recovered text:** `markUnsaved($side, $lines)` says that a side was opened with text its file does not hold. `revision($side)` is a number for the text as it is. See [recovery](/app/recovery.md).

## Saving with a backup

```php
$backups = new Backups($folder, keep: 5);                  // config/backups.php

$outcome = $backups->saving($path, time(), fn () => $editing->save($side, $confirmed));

$backups->of($path);                                       // the backups of a file, the newest first
$backups->folderOf($path);                                 // <folder>/<SHA-1 of the path>
```

- **The file at the path is copied before the save is called**, as it is on disk then. When the save answers anything but `SAVED`, or throws, the copy is taken away again. After `SAVED`, the backups of that file beyond the newest `keep` are deleted.
- **Where no file is at the path**, the save is all that happens, and no folder is made.
- **When the copy cannot be written** it throws `SaveFailed`, which names the file and the folder, and the save is not called.
- **A backup's name** is `<YYYYmmdd-HHMMSS>-<the file's name>`, from the time that is given, in UTC. A further one of the same second has a number after the time, one more than the highest there is: `20261228-101500-2-notes.txt`.
- **The newest** is the one with the latest time in its name, and of one second the one with the highest number. The times of the files on disk decide nothing.
- **The folders are made with mode 0700 and a backup with 0600**, whatever the file allows.
- **The copy is written as `.part`** in the file's folder and is given its name by a link once it is whole, so no name stands for a part of a file and a name that is taken is never replaced.
- **A path that is not absolute** is taken from the working directory. A symbolic link is backed up under its own path and name, with the bytes of the file it leads to.
- **Whatever else is in a file's folder** is neither listed nor deleted.

# How an alignment crosses to a worker

```php
$caret = $editing->paste(Side::LEFT, $at, $text);   // the text is in, its step is on the history
$pending = $editing->pasteAlignment();              // null when there is nothing to align

$found = $pending->find();                          // the slow part: in a gig, or here
$editing->apply($found);                            // false when anything has changed since
```

- `PendingAlignment` holds the two documents, or for a paste the texts of its lines, with settings, the rows and a number. `FoundAlignment` holds the rows that were found, compared already, or for a paste blocks, and the same number. A gig needs nothing else and answers with nothing else.
- The number is the comparison's state. It counts every change of text or rows, undo and redo included, so a result is taken only when nothing at all has changed since it was asked for. The view keeps edits waiting while the work runs, or lets them through and loses that alignment. Saving does not count.
- A paste's alignment becomes part of its step: one undo takes both back.
- Recompare is `apply($editing->recomparison($settings)->find())`. It keeps edits, edit states and what is modified, and clears the history.
- *Reload Files* is `reload($editing->source()->read())`, where the read can be a gig's. Both files are read and both sides lose their edits; ask about unsaved text first.
- `new EditableComparison($pair, isGrowing: true)` is one whose rows are still being found. It can be shown, and refuses every edit.
- Reloading one side is `applyReload($editing->sideReload($side)->read())`, and `sideReload($side, $file->readAs($encoding))` reads it in another encoding, or with null in the one its bytes show. The work reads the file, in the encoding chosen for it, and aligns it with the other side's lines as they are now. The side then has the text on disk, a new stamp, no edit marks and nothing to save. The other side keeps its `Document`, edit marks, modified state, chosen encoding and whether it can be edited. The history is cleared, because its steps name lines that are gone.
- A reload that throws `ReadFailed` leaves everything as it was.

# How it works

- **Every edit is one kind of thing.** A command says which line stands on which row. `Draft` works out what follows: rows without a line go, every line but the last has an ending, no two endings run together, a file keeps one line, changed rows are compared. The result is a `Change`: rows before and after, lines before and after. Undo applies it backwards. No command has its own way back, so undo is exact.
- **Line numbers in rows below** are shifted once for each change, not once for each line.
- **Edit states follow the line objects.** An edit puts new `Line` objects in and an undo puts the old ones back, so a state never has to be moved along. After a save the lines in the file are noted; a line that undo brings back and that the file does not hold is *edited*.
- **Modified is a number.** Each text has a revision that undo restores with it. A side is modified when its revision is not the saved one.
- **A run of typing in one line stays one change**, however long it is.

# What was measured

On the development Mac on 2026-12-26, PHP 8.4 without a JIT, on two files of 20,000 lines and 1 MB that differ by a section of 500 lines.[^tests]

| Operation | Time |
|---|---|
| Typing a character within a line | 0.14 ms; the first one 1.3 ms |
| Undo or redo of 201 typed characters | 0.12 ms |
| Enter in the middle of the file, or its undo | 5 ms |
| Copying the section of 500 rows across | 6 ms; undo and redo 3.4 ms |
| Copying all 20,001 rows | 123 ms; undo 10 ms |
| Pasting 500 lines | 6 ms; aligning them 1.3 ms, applying that 0.8 ms |
| Indenting all rows | 101 ms |
| Recompare | 1 ms to gather, 48 ms to find, 35 ms to apply |
| Counting the sections | 3.5 ms |
| Saving 1 MB | 12 ms |

Memory peaked at 42 MB. The tests assert results, not times.

On the same Mac, by hand: an extended attribute was still on a file after a save, and a file locked in Finder was reported as write-protected, refused, and left with no temporary file beside it.

# Decisions

| Decision | Reason |
|---|---|
| When complete lines go in before a line's text, that line keeps its row and the new lines go above it, filling the gaps there from the top. So Enter at the start of a line moves nothing else out of step | No character of the old line changed, so the others are the new ones |
| On an empty line, text goes on that row and further lines go below | It is typing within a line. Enter again and again then moves down, as expected |
| Deleting from the start of one line to the start of another takes whole lines out, and the line after them keeps its row | The text is the same either way, and *Select Section, then Delete* must leave gaps, not pull the next line up |
| Typing on a gap fills the first gap of the run, not the one the caret stands on | "After the nearest line above", and a new line fills the gap directly below |
| *Past the end* is any gap below the side's last line, or a row below them all. The blank lines fill the gaps between | It is where the view draws rows past the end of the shorter file |
| Text that ends with a line ending, put on a gap with lines below, adds no extra empty line | The line below already starts where the text ends |
| Enter on a gap makes one new line | There is no line to break |
| A selection that starts on a gap starts with the line below; one that ends on a gap ends with the text of the line above | It takes only what the selection shows, and joins no lines the user did not see selected |
| Backspace, Delete and the word and line commands do nothing on a gap | There is no text there |
| Auto indent takes the leading whitespace that stands before the caret | Taking all of it would indent the rest of the line twice |
| Backspace goes back to the indentation of the nearest line above that has text and less of it; without one, it takes one character | "The previous indentation level". Tab stops of 8 would skip a level in a file indented by 4 |
| Backspace and Delete take a letter with its accents, or a joined emoji, as one character | It is one character on screen. Positions still count bytes |
| *Delete Word* means the word the caret touches, else what follows it. *To the start* and *to the end of a word* pass whitespace, take one word or one symbol, and at the edge of a line join it with the next | The view's double-click rule, and common practice for the edges |
| Indent and unindent pass over empty lines. A level is a tab, or as many spaces as the tab stop | No trailing whitespace is made |
| *Delete Line* on the last line makes the line above the last. On the only line it leaves an empty file | As `Document` already does |
| A run goes on only when the next command is given where the last one left the caret. Deleting a selection, and typed text with line breaks, are steps of their own; typing over a selection starts a run | The caller says when the caret moves, and a run cannot be wrong if it forgets. Only typing and deleting, by character or by word, run together |
| A command that changes nothing leaves no step, ends no run and keeps what can be redone | There would be nothing to undo |
| A copied line that is the same already keeps its state. Copying a row that is the same does nothing | It was not edited |
| When line endings are compared, a copied line's ending is not copied onto a line that stays the last of its file | The last line has no ending. Copying the row below brings the final newline |
| A line's state is *edited* when its ending changed, such as the old last line when a line is added after it | Its bytes in the file change |
| An ending that has to change so that the file is read back as the same lines, as [documents](text-documents.md) do it, is part of the edit's step, and its line is *edited*. After a copy with line endings compared, that row may still differ in its ending | Undo has to put it back. Keeping every line comes before copying an ending exactly |
| A reload of one side is also refused when that side was saved since it was asked for; a save of the other side does not matter. A reload of both is refused when either side was saved since | The file read may be the one from before the save, or at the path from before *Save As* |
| A reloaded side can be edited or not as before | Editing is turned off by the user, not by the file |
| After an undo past a save, the lines that came back are *edited*, not *unchanged* | The file on disk holds something else |
| A side whose folder cannot be written is read-only. A file that is only marked write-protected can be edited, and saving asks | A write-protected file can still be saved, once the question is answered yes |
| A side whose file is gone is modified, and saving it asks nothing | A save makes the file again |
| Saving compares size and time right before writing. A change to the same size within the same second is not noticed | Size and time are what is checked, and PHP gives whole seconds |
| `saveAs()` replaces a file that is there without asking | The save panel has asked |
| Saving in another encoding makes it the side's encoding, and reload then reads with it. A mark is written for UTF-16, and kept for an encoding that had one | The dialog's list of encodings needs it |
| Saving with characters lost is not offered | The user would lose text; another encoding saves all of it |
| The temporary file starts as a copy made by the system's `cp`, whose bytes are then replaced. If that does not work, only the permissions are carried over | Extended attributes and tags are to be kept, and PHP's `copy()` keeps none. A write-protected file is written from nothing, because its locks would be copied too |
| A side with no file is written in the encoding of the other, with its mark, and an empty text takes the other's line endings | Copying a whole file to where there is none then gives the same bytes |
| `FileStamp` is a class of its own beside the one in `App\Folders\Contents` | The two engines do not import each other |
| A backup is written before the save is tried, and taken away when the file was not replaced | Whether a save replaces the file is known once it has. Whatever can go wrong with the backup goes wrong while the file is still as it was |
| The time in a backup's name is in UTC | The names stay in the order of the saves where clocks are set back an hour in autumn |
| The newest backups are told by their names | The times of the files change when the folder is copied or restored |
| The number of a further backup in one second goes on from the highest there is | A lower number that became free when older backups were deleted would make the newest look older |
| A backup is for the user alone, whatever the file allows | As a record of unsaved text is |

Recompare clears the history, nothing is aligned again after typing, and pasted text keeps its own line endings. Nothing here watches the files: the app does, with `Workspace\FileWatch` (see [editing in the text view](/app/text-editing-view.md)).

A save replaces the file, so another hard link to it keeps the old bytes.

# Tests

`tests/Unit/Text/Editing` and `tests/Unit/Text/Saving`.[^tests] `EditedPairs` writes a comparison as one string for each row, such as `a|a` and `b|~`, and reads it back the same way.[^fixtures]

- Each row of the typing table and of the copy table; the rules for endings and for the last line.
- What is one step, for every command; the caller's value; modified state and edit states through save and undo.
- Seeded random commands on both sides, undo and redo among them. The files mix all three kinds of ending. After each command, every line has its row, every row its result, and both sides are read back from their bytes as the same lines. Undoing everything gives the bytes, rows and edit states of the start, and redoing gives each state again.
- Putting text in and taking it out held against the same on a plain string.
- Saving on real files in a temporary folder.
- Backups on real files, at given times: their names and modes, which of them stay, what is left when a save asks, fails or makes the file, and folders that take nothing.

[^code]: App\Text\Editing
[^saving]: App\Text\Saving
[^tests]: Unit tests of editing, with those of saving beside them
[^fixtures]: EditedPairs (comparisons written and read as pictures of rows)
