---
type: Module
title: Editing in the text view
description: Typing, copying across, undo, saving, closing with unsaved text and files changed on disk, as the text comparison's tab, its commands and its view carry them out over the editing engine, and the decisions behind them.
tags: [codecompare, text-view, text-editing, commands, saving, unsaved-text]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: workspace
    resource: ../../app/Workspace
    title: TextEditor, TextSaver, UnsavedText, DiskCheck, SavedRows, Questions, Clipboard
  - id: commands
    resource: ../../app/Commands
    title: TextEditCommands, TextFileCommands and AppCommands
  - id: provider
    resource: ../../app/Providers
    title: WindowQuestions, WindowClipboard and WindowGuard
  - id: component
    resource: ../../resources/components/text-view.sharp.php
    title: The TextView component
  - id: tests
    resource: ../../tests/Feature/Workspace
    title: Without a window; also in tests/Feature/Commands, tests/Unit/Drawing/EditedSceneTest.php and tests/Feature/TextComparisonTest.php
  - id: runs
    resource: the app on AppKit, driven from inside its own process on 2026-12-26
    title: Runs of the app
---

# The parts

| Class | For |
|---|---|
| `Workspace\TextEditor` | What a key, a copy button or a command does to the texts, at the caret and the selection |
| `Workspace\TextSaver` | Saves a side, with every question on the way, and with a backup of the file it replaces when the settings ask for one |
| `Workspace\UnsavedText` | Asks about unsaved text before something would drop it, then goes on |
| `Workspace\DiskCheck` | Looks whether the files changed when the tab or the window comes to the front, or `FileWatch` says so, and asks which to read again |
| `Workspace\FileWatch` | A resource on the loop that wakes it when another program changes a file of the active tab's text comparison, while the window stays where it is. It uses the framework's `FileChange` wake through `Loop::resource()`, where `Loop::supports()` says the loop can wait for files; elsewhere it joins nothing. A file that woke the loop is let go of once and watched anew, since a program that saves by putting a new file in place leaves the watch on the old one |
| `Workspace\SavedRows` | Has the folder comparison look again at a file that was saved |
| `Workspace\Questions`, `Question`, `Clipboard` | What the workspace needs of the window. `Window\WindowQuestions` and `WindowClipboard` do it with the toolkit; a test gives its own |
| `Workspace\Leaving` | What closing a tab, going home and quitting ask through: first about a run under way, such as a [comparison of contents](compare-contents.md) or a [copy](copy-and-move.md), then about unsaved text. `quit()` also waits for the files that are being changed |
| `Workspace\FilesInHand` | Lets the app end only when no worker has a file in hand |
| `Window\WindowGuard` | Holds the window open while `Leaving` has something to ask or a file is being changed, has a signal to stop wait for such files, and calls `DiskCheck` when it gets the focus |
| `Text\Viewing\CopyButtons`, `CopyMark`, `Viewpoint` | Which rows have a copy button and what it would do; what an undo comes back to |
| `Commands\TextEditCommands`, `TextFileCommands`, `AppCommands` | The commands that change texts, those that save, reload and recompare, and Quit |

`TextEditor` has the engine carry out one command, places the caret where it says, and attaches the caret and the scroll position from before and after to the step. Whoever calls it tells the workspace.[^workspace]

# While the texts are being worked on

`TextComparison::whenFree()` does something now, or once what is being read or aligned is done. Every edit goes through it, and so do undo and saving. After an edit has been held, moving the caret waits behind it, so what was typed stays in order.

A paste asks for `TextWork::ALIGN_PASTE`. `TextReader` has a worker align its rows, applies the result as part of the paste's step, and then does what was held. The strip for work in progress shows only when that takes longer than 0.3 seconds, or the panes would jump at each paste.

# Commands

| Menu | Commands |
|---|---|
| File | Save File (Primary+S), Save File As… (Primary+Shift+S) |
| Edit, in the place of the standard items | Undo and Redo with the name of the step (Primary+Z, Primary+Shift+Z), Cut, Copy, Paste (Primary+X, C, V) |
| Edit | Delete, Delete Line, Delete to Start of Line (Primary+Backspace), Delete to End of Line (Ctrl+K), Delete Word, Delete to Start of Word (Alt+Backspace), Delete to End of Word (Alt+Delete); Insert Line Before (Ctrl+Shift+Enter) and After (Ctrl+Enter), Increase and Decrease Indent (Primary+], Primary+[); Copy to Right and Left (Primary+Alt+Right, Left), Copy to Other Side, Copy Line to Right and Left (Primary+Ctrl+Right, Left), Copy Line to Other Side |
| Actions | Reload Files (Primary+R), Recompare Files (Primary+Shift+R), Swap Sides |
| The application menu | Quit (Primary+Q) |

`Command` has two more parts for them. `replaces` names an item of the bar in `config/ui-toolkits.php` whose place the command takes. `caption` gives the title as it is now.[^commands]

Undo, Redo, Cut, Copy, Paste and Select All leave the Edit menu to the toolkit's standard items while the text has not the keyboard (`Comparison::$hasKeyboard`), so those keys act on the path that is being typed. The commands that delete part of a line are disabled then. The same goes for Select All and Delete in the folder view.

Keys that only have Control or Option do not all reach the menu while the canvas has the keyboard. The system makes editing commands of most of them, and the view tells Return with Control or Option apart by the key.

# Saving and closing

| What comes up | What is asked |
|---|---|
| The file was changed on disk since | Replace, Cancel |
| It is write-protected | Save, Cancel |
| Nothing can be written there | The reason is shown and the save panel opens |
| The backup of the file cannot be written | The same, and the file is not saved |
| The encoding cannot hold the text | Save as UTF-8, Save as UTF-16, Cancel, with the characters |
| Closing, home, quitting, reloading, swapping the sides, another file on a side | For each unsaved side: Save, Cancel, Discard. Nothing is done until all are answered |
| One file changed on disk | Reload, Not Now. With unsaved text on that side: Keep Mine, Reload, and what would be lost. Asked once for each change |
| Both files changed on disk | Reload Both, Reload Left, Reload Right, Not Now; with unsaved text on a side, Keep Mine comes first |

- A save under another name gives the tab's session the new path (`Workspace::savedAs()`). The texts and the history stay. The folder comparison's row is no longer the tab's then.
- After a save the row's folder is read again. When both files there are the ones that are open, the row also gets what comparing the texts found, so that two files merged to the same bytes show as the same whatever their times. A tab whose sides were swapped tells the row of each file on the side the row has it.
- While something is being asked, no command of the menu bar runs.
- Unsaved text is written down while it is edited, for the case that the app ends without asking: see [recovery](recovery.md).

## A backup before a save

*Keep a backup of a file before saving over it* in the [settings](settings.md) is off until the user checks it, and holds from the next save on. With it on, a save that replaces a file first copies the file, as it is on disk at that moment, into the folder for backups (`config/backups.php`, `storage/app/private/backups`).

- A backup is `<folder>/<SHA-1 of the file's path>/<YYYYmmdd-HHMMSS>-<the file's name>`, with the time of the save in UTC. A further save in the same second has a number after the time, from 2 on: `20261228-101500-2-notes.txt`.
- The folders are for the user alone (mode 0700) and so is a backup (0600), whatever the file itself allows.
- The 5 newest backups of a file stay (`keep`), and older ones are deleted after each save. The newest are those with the latest time in their names, and of one second those with the highest number.
- A save that makes the file has nothing to back up: a new file, one that is gone, a name under *Save File As…* that no file has. A file that *Save File As…* replaces is backed up.
- A save that asks first leaves no backup until the user has said yes. What is kept then is the file as it is at that moment, so after *Replace* it is what the other program wrote.
- When the backup cannot be written, the file is not saved: it is as it was, nothing is left beside it, the notice says that its backup could not be written and in which folder, and the save panel opens. A place where no file is takes the text.
- With the box cleared, a save does what it does without backups and touches nothing in their folder. The backups that are there stay.

## A side with no file

A row with a file on one side opens with a new file on the other. Its path is where the file would be, the bar above it says "New file", and typing and copying across work. Nothing is on disk until it is saved. Then the folder's row has both files.

- Where the row's folder is missing on that side too, the side has no path, and saving opens the save panel. No folder is made.
- The new file takes the encoding, the byte order mark and the line endings of the other side, so copying all of it gives the same bytes.
- When another program has made a file there meanwhile, saving asks before it replaces it.

# Around the texts

| Part | Shows |
|---|---|
| A bar above each side | Time, size, file format, encoding and line endings of the file on disk (`TextFileInfo`) |
| The encoding in that bar | A button with a menu: As Found in the File, and the fifteen encodings. The one chosen is checked (`EncodingChoice`) |
| Copy buttons | A yellow arrow towards the other side for a section and a blue one for the selected rows, a red cross when only lines are taken out there, both when some are |
| Change bar, and a strip in the thumbnail | Yellow for lines that are not saved, green for those that were edited and saved |
| Under each side | Line and column of the caret, and what is there in the file's format |
| Line details | The two lines of the caret's row under each other, with every space, tab and line ending marked (`DetailsScene`, `DetailsPainter`) |
| Status bar | Sections, what the caret's row is, Insert or Read-only, the load time |

# Decisions

| Decision | Reason |
|---|---|
| Unsaved sides are asked about one after another, not with check boxes in one dialog | An alert has only buttons. The answers are the same |
| Tab indents when several lines are selected, and Shift-Tab unindents | Replacing the lines with a tab is not what is meant |
| Typing over whole rows replaces the group the caret is in; a paste that ends with a line ending takes the last row's ending too | Whole lines go in for whole lines |
| Characters selected over hidden rows cannot be typed over or cut. Copying them leaves the hidden rows out | They would change lines the user does not see |
| A copy across says when rows that differ were hidden and left out | The user cannot see that they were left out |
| Choosing an encoding reads that side from disk again. Unsaved text of the side is asked about first, *Keep Mine* or *Read Again*; the other side keeps its text | The bytes on disk are what the encoding is about |
| The choice holds while the files are open, over a reload, a save and a swap of the sides, and is not remembered after that | The bytes show the right encoding of nearly every file, and a remembered wrong one would be hard to notice |
| The copy button of the selection is there when whole rows are selected or more than one row, whether or not anything in them differs. Pressed where the other side has the same already, it says so in a notice | A word selected in a line is not a choice of rows. One line is copied by a click in the gutter and one on the blue arrow, wherever the line is |
| The button on the other side's gutter stays with its section | The selection is on one side |
| A file that changed on disk is never read again without a question, and both are asked about at once | The text on screen does not change under the user. One question serves for both files |
| *Read-only* stands in the place of *Insert* | The status bar has no other place for it. Unsaved text shows on the tab, in the gutter and by the Save button above the side |
| The file format is always "Everything Else", and every character "Default text" | The app has no formats yet |
| An edited side's unsaved mark is announced at once, everything else a tenth of a second after typing rests | The window must not close in between |

# What was measured

On the development Mac on 2026-12-26, in the app at scale 2, on two files of 20,000 lines:[^runs]

| Case | Time |
|---|---|
| From a typed key to other pixels on the canvas | 50 ms in the middle, from 46 to 77 |
| Return, which adds a row | 91 ms, from 82 to 106 |
| The longest turn of the loop while typing 30 characters a second | 31 ms |

About 14 ms of a key, measured without a window, is the app's own: counting the sections, and the marks and edited lines of the thumbnail. The rest is painting.

# What it waits on

- **One dialog for both unsaved sides**, with check boxes, and **the list of all encodings when a save cannot keep a character** are not built. Topside has the dialog that holds a view.

[^workspace]: TextEditor, TextSaver, UnsavedText, DiskCheck, SavedRows, Questions, Clipboard
[^commands]: TextEditCommands, TextFileCommands and AppCommands
[^runs]: Runs of the app
