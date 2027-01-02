---
type: Module
title: Copy and move to the other side
description: Copy to Left and Right, Move to Left and Right in the folder view — the plan the user agrees to, how one file is written so that it is never partial, the run on the worker pool, and how the rows are made true again.
tags: [codecompare, folder-view, copy, move, files, workers]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: engine
    resource: ../../app/Folders/Transfers
    title: App\Folders\Transfers
  - id: service
    resource: ../../app/Workspace/Transfers.php
    title: Transfers, with TransferCounter, TransferRun and TransferredRows beside it
  - id: dialog
    resource: ../../resources/components/transfer-files.sharp.php
    title: The dialog's view
  - id: tests
    resource: ../../tests/Unit/Folders/Transfers
    title: Unit tests of the engine; also TransfersTest, TransferCommandsTest, KeptViewTest and tests/Feature/TransferFilesTest.php
---

# The way through

1. `folders.copy-left`, `copy-right`, `move-left` and `move-right` call `Transfers::ask($tab, $action, $to)`.[^service]
2. A `TransferCounter` has the folders concerned read again on both sides, and then makes a `Plan` while the loop turns.
3. `TransferQuestion` shows the plan. `App\Window\WindowTransferQuestion` is the one with a window. The button that starts is enabled once the plan is finished.[^dialog]
4. The plan that was shown is the plan that is carried out, by a `Run`: one gig for each item, four at a time.[^engine]
5. The strip shows the run as it shows a content comparison. Both are a `ShownRun`.
6. At the end `TransferredRows` has the folders read once more and puts the selection and the open folders back.

| Class in `App\Folders\Transfers` | For |
|---|---|
| `Action` | Copy or move |
| `FolderPlan`, `Structure` | The same for a folder outside the comparison, laid out in one of three ways: see [the file actions](file-actions.md) |
| `Carrying` | What a run copies or moves and between which two folders, which both plans can say |
| `Plan`, `Item` | What a selection comes to: every file, link and folder, where it goes, what it replaces |
| `Task`, `Outcome` | One item as a worker is handed it, and what became of it |
| `Transfer` | Carries out one task |
| `SystemCopy` | The system's `cp`, which keeps times, permissions and extended attributes |
| `Place` | A path beneath a base folder, which cannot lead out of it |
| `Disk`, `TransferFailed` | Calls that say why they failed, in the system's words |
| `Undisturbed` | Holds back a signal to stop while an item is worked on, from the worker and from the copy command it starts. On a Mac that is for the whole process, so workers count themselves, and the last one lets it in. What keeps the app itself from ending meanwhile is `Workspace\FilesInHand` |
| `FolderRemoval` | Removes folders that a move has emptied |
| `Gigs\TransferItem`, `RemoveEmptyFolders` | The gigs: one item, and the folders a move has emptied |
| `Run`, `Summary` | The run and its result line. Where it stands is a `Folders\Runs\Stage` |

# What the runs share

Comparing contents, copying or moving, deleting, changing files where they are and synchronizing are each a run on the worker pool, and what they have in common is written once, under `App\Folders\Runs`.

| Class | Holds |
|---|---|
| `Runs\BatchedRun` | Who listens, the rows that changed since they were last told, when the run began and ended, the loop's stop, and the telling in batches. The end is told once. `Contents\Run` and `Sync\Run` are such runs; the second carries out runs of copying and deleting one after the other |
| `Runs\ItemRun` | A run through the items of a plan, one task for each: the stage, what is under way, the outcomes, how many are done and failed, starting, stopping, and handing items to workers. `Transfers\Run`, `Deletion\Run` and `Alterations\Run` are these |
| `Runs\Stage` | Not started, working, stopping, clearing, over |

The same holds one layer up, in `App\Workspace`. `TabRuns` keeps the runs of one kind that the open tabs have under way, tells who listens of their progress, stops a run whose tab is closed or shows something else, and hears of the end; `ContentCompare`, `Transfers`, `FolderTransfers`, `Deletions`, `Alterations` and `Synchronizations` are these, and say how a run is asked for, started and followed up. `ShownRun` is the run as the strip shows it, with `ContentRun`, `TransferRun`, `DeletionRun`, `AlterationRun` and `SyncRun` saying only their own wording. The questions with a dialog are asked through one `Window\WindowDialog`.

A run says only what is its own: what a worker is given for an item, the gig, what an item that broke off is told as, when an item has to wait, and what happens when nothing is left. A move takes away the folders it emptied before it is over, and a deletion into the trash is done on the loop, some items a turn.

# How one file is written

1. Every folder between each base folder and the file must be a real folder. None may be a link.
2. Missing folders are made on the other side.
3. The target must be what the plan said: nothing, or a file with that size and time.
4. The source is copied to `.codecompare-` and 16 hexadecimal digits in the target's folder, and sent to the disk. `App\Folders\TemporaryName` makes the name.
5. The copy is compared with the source byte for byte. The source must still have the size, times and identity it had before.
6. The target is checked again, and the temporary file is renamed over it.
7. For a move the target is compared with the source once more. Only then is the source removed.

Whatever fails, the temporary file is removed and the item is reported with the reason. The others go on.

# What a kill leaves

| What happens | What is left |
|---|---|
| Stop, or the tab closes | Each worker finishes its item. Nothing more is begun |
| A worker breaks off while the app goes on | The old file. The app knows the name of the temporary file and removes it |
| The app quits, its window is closed, or it is ended with Control-C or a signal to stop | Nothing more is begun, and the app ends once the items under way are finished. A very large file holds up the end of the app |
| A second signal comes meanwhile, the app is killed, or the computer goes off | The items under way, at most four, are broken off. Each leaves the old file or the new one, never a part of one, and may leave a temporary file. A source is not removed before its copy is in place |

The workers are threads of the app, so they end with it: the pool ends them as the loop stops, whatever they are doing. `Workspace\FilesInHand` therefore stands before every way the app ends. It stops the runs that change files, those of closed tabs too, and lets the app go when the last of them is over. Quitting and closing the window come to it through `Leaving::quit()`, and a signal through the loop's `onStopSignal()`; nobody is asked anything then. The folder view does not show a temporary file that was left, and a later reading of its folder removes it.

This was tried on 2027-01-01 with the app's own services and no window. Six files of 150 MB were copied and moved, and the app was ended by Quit, SIGTERM and SIGINT as the first were under way: each time four were finished, two were not begun, and no temporary file was left. A worker that was killed with the app at three moments within half a second, moving 400 MB, left the source whole and the target as it was.

A temporary file is never a row. Reading a folder leaves out every file and link under such a name, and removes the regular files among them whose status last changed more than an hour ago. Until then, and where it cannot be removed, the file stays without being shown. A link that was left behind is not removed. More is in [the folder engine](/engines/folders.md).

# Decisions

| Decision | Reason |
|---|---|
| A direction applies when a row is selected on the other side and has an entry there. The context menu has only the directions that apply | "The one that applies" |
| The folders are read again before the numbers are shown | A file edited since the tab opened would be replaced without a word |
| A target that is not what the plan showed is not replaced, and is reported | The user agreed to replace what they were shown |
| An item is a file, a link or a folder. Folders that exist on both sides count too | The result line then agrees with the counts in the dialog |
| "Newer" is what the rows show as newer, with the comparison's time tolerance, also when times are not compared | The warning and the red names then agree |
| Hidden items are what a display or name filter hides beneath a selected folder. A file whose name is filtered out on its own side only counts as hidden | As Compare Contents does |
| A pair written in two ways, such as `Readme` and `README`, keeps the name the target has | One file must not become two, or disappear on a disk that ignores case |
| Files paired without their extension do not replace each other | `a.txt` is not `a.md` |
| A folder that a move has emptied is removed even when only the files in it were selected. One that was empty before and was not selected stays | "Folders emptied by a move are removed" |
| Emptied folders are also removed after Stop | The files in them were moved |
| A file marked read-only is replaced; one locked in Finder is not | Git marks its objects read-only. The system refuses for a lock, and that is reported |
| A lock on the source is not copied | A locked temporary file could not be renamed |
| A new folder has the permissions of the one it stands for, and its owner can always write in it. Its time, tags and other attributes are not copied | It has to be filled. A folder's time is never compared |
| Two items whose targets differ only in letter case or Unicode form are never under way together, and the second does not replace the first | The other disk may take them for one file |
| A link that the comparison follows is copied as a link | Nothing is read or written through a link |
| Two base folders that are the same, or inside each other, are refused with a notice. They are told apart by what the disk says, not by their paths | A move could remove the only copy |
| A copied file shows as compared, with `=` | Its copy was checked byte for byte. It also clears an earlier difference between files of the same size and time |
| Compare Contents, Swap Sides and choosing another folder wait while files are copied | They would read files that are being written, or drop the run |
| Copy and move wait while contents are compared | One operation at a time |
| Return copies. On a move it presses Cancel, as Escape does | A move takes files away |

# What was seen

In driven runs of the app on the development Mac on 2026-12-26, on folders made for it. The workers were processes of their own then, and went on when the app ended:

- 10 items copied to the right became *same*, with an extended attribute kept and a warning for the one newer file.
- Stop while 400 files of 3 MB were being moved: 107 were moved, 293 were not, none was partial, and no temporary file was left.
- A worker killed while it copied 400 MB: that file was the old one, the other 11 were new, and no temporary file was left.
- The app killed, and in another run quit after its question, while it replaced 12 files of 400 MB: each file was the old or the new one, and no temporary file was left.
- 5,000 read-only files of 400 bytes in 258 folders moved in 5.9 seconds. Another process looked at them 1,230 times meanwhile, and never found one on neither side.

[^engine]: App\Folders\Transfers
[^service]: Transfers, with TransferCounter, TransferRun and TransferredRows beside it
[^dialog]: The dialog's view
