---
type: Module
title: The file actions
description: What the menu of a row does besides opening, comparing, copying between the sides and deleting — opening outside, comparing two items, copying to a folder, renaming, attributes, times, excluding, new folders, ignoring, reports and synchronizing.
tags: [codecompare, folder-view, commands, files, synchronize, report]
status: draft
generated: { by: claude/opus-5.6, at: 2027-01-01T00:00:00Z }
sources:
  - id: commands
    resource: ../../app/Commands/FileCommands.php
    title: FileCommands
  - id: forms
    resource: ../../app/Workspace/Forms
    title: The forms, and FolderQuestion that asks for them
  - id: engines
    resource: ../../app/Folders/Alterations
    title: App\Folders\Alterations; also Folders\Sync, Folders\Transfers\FolderPlan and Text\Reporting
  - id: tests
    resource: ../../tests/Feature/Commands/FileCommandsTest.php
    title: Each command from the menu to the disk; also FormDialogsTest, and unit tests beside each engine
---

# What each does

| Item | Does | Can be chosen |
|---|---|---|
| Open With ▸ Default Application, Other Application…, Show in Finder | Has the desktop open the selected files and folders, or show them | Something is selected that is there |
| Compare To… | Waits for a second click, and compares the two in a tab of their own. Escape leaves it | One item is selected, on one side |
| Copy to Folder…, Move to Folder… | The same careful copy as to the other side, to a folder that is typed or chosen | Something is selected on one side only |
| Rename… | One name, or a mask or a regular expression for several | Something is selected |
| Attributes… | Who may read, write and run. Only the boxes that are touched change anything | Something is selected |
| Touch… | Sets the time, or takes that of the other side | Something is selected |
| Exclude… | Adds the item, its name or its extension to the name filter. Nothing changes on disk | Something is selected |
| New Folder… | In the selected folder when it is open, and otherwise beside what is selected | There is a folder on a side |
| Copy Filename | The full paths, the left side first, a line each | Something is selected |
| Ignored | The rows, with all beneath them, count as the same | Something is selected |
| File Compare Report… | Writes what differs in the selected pairs to a web page or a text file | A pair of files is selected |
| Synchronize ▸ | See below | Something is selected, and both sides have a folder |

A selected folder stands for itself when it is renamed, touched or given attributes, and for all that is in it when it is copied or synchronized.

# Synchronize

| | Newer on the left | Newer on the right | Different | Only on the left | Only on the right |
|---|---|---|---|---|---|
| Update Right | copied right | | | copied right | |
| Update Left | | copied left | | | copied left |
| Update Both | copied right | copied left | | copied right | copied left |
| Mirror to Right | copied right | copied right | copied right | copied right | deleted |
| Mirror to Left | copied left | copied left | copied left | deleted | copied left |

`Folders\Sync\Plan` sorts the rows by their status and hands them to the plans that [copying](copy-and-move.md) and [deleting](delete.md) have, so every check those make is made here too. Copying comes first and deleting last. What a filter hides, what is ignored and what is in a folder that cannot be read is left alone. What is deleted goes to the Trash unless the user unchecks it.

# How it is built

`FolderQuestion` shows a `Form` in a dialog, one of `FolderDialog`, and answers whether the user agreed. `App\Window\WindowFolderQuestion` is the one with a window. A form knows what is wrong with it and whether it can be agreed to, and is tested without its view. The work runs on the workers: `Alterations`, `FolderTransfers` and `Synchronizations` are `TabRuns`, and the rows they change are read again by `TransferredRows`.

| Class | For |
|---|---|
| `Folders\Alterations\Alteration`, `Item` | Something done to one file, link or folder where it is, as plain data for a worker; the same with its row |
| `Renaming`, `Permitting`, `Stamping`, `Making` | The four alterations: another name, attributes, a time, a new folder |
| `NewNames` | New names from old ones, by a mask or a regular expression |
| `Work`, `Run`, `Summary` in `Folders\Alterations` | Which of the four a run does and the words for it, the run, its result line |
| `Folders\Sync\Direction`, `Plan`, `Run`, `Summary` | The five ways of the table above, what one comes to, the copying and then the deleting as one run, its result line |
| `Folders\Reach` | How much is left out when a row is excluded: the place, the name or the extension |
| `Text\Reporting\Report`, `Order`, `Format`, `Extent` | Writes a report; what is asked for, as plain data for a worker; web page or text; which rows it has |
| `Workspace\FileReports`, `OutsideApps` | Have a report written; hand files to other applications and show where they are |
| `Workspace\FolderTransferCounter`, `SyncCounter` | Make the plan while the dialog is open, after the folders were read again |
| `Workspace\Forms\FolderTransferForm`, `RenameForm`, `PermissionsForm`, `TouchForm`, `ExcludeForm`, `NewFolderForm`, `ReportForm`, `SyncForm` | What each dialog asks for |
| `Gigs\AlterItem`, `OpenOutside`, `WriteReport` | The gigs |

Compare To… keeps the first item in `FolderComparison::$comparesNext`, and `FolderBrowser::compareNext()` takes the second. Two files go together, or two folders. Ignored is `Tree::ignore()`, which marks the row; `Row::isIgnored()` also looks at the folders it is in.

# Decisions

| Decision | Reason |
|---|---|
| A rename never replaces anything, and a clash is told while the name is typed | A file would be lost without a word |
| The `*` and `?` of a mask stand for what differs between the names | `shot?.png` to `holiday-?.png` then does what it looks like. Counting places in the name does not |
| What is in a folder is renamed before the folder, and names one at a time | The path of each is still right when its turn comes |
| Links are renamed, but their attributes and times are not changed | The system would change what the link leads to |
| Times are typed in the zone the rows show them in | The app's own clock is in UTC |
| Excluding an item leaves out that place alone, unless its name or extension is chosen | The least that was asked for |
| Ignored is kept for as long as the comparison is open | It is about these rows, not about the session |
| A report is written by a worker, and a pair that cannot be read is told of in it | The others are still of use |
