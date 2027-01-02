---
type: Module
title: Delete
description: Delete in the folder view — the plan the user agrees to, what goes to the system's trash and what is deleted for good, which folders stay, and how the rows are made true again.
tags: [codecompare, folder-view, delete, trash, files, workers]
status: draft
generated: { by: claude/fable-5.2, at: 2026-12-27T00:00:00Z }
sources:
  - id: engine
    resource: ../../app/Folders/Deletion
    title: App\Folders\Deletion
  - id: service
    resource: ../../app/Workspace/Deletions.php
    title: Deletions, with DeletionCounter, DeletionRun, DeleteQuestion and Trash beside it
  - id: dialog
    resource: ../../resources/components/delete-files.sharp.php
    title: The dialog's view
  - id: tests
    resource: ../../tests/Unit/Folders/Deletion
    title: Unit tests of the engine; also tests/Feature/Workspace/DeletionsTest.php and tests/Feature/DeleteFilesTest.php
  - id: run
    resource: the app on AppKit, driven from inside its own process on scratch folders on 2026-12-27
    title: What was seen in the running app
---

# The way through

1. `folders.delete`, "Delete…" in Actions and in a row's menu, on Command-Backspace, calls `Deletions::ask($tab)`.[^service]
2. A `DeletionCounter` has the folders concerned read again, and then makes a `Plan` while the loop turns.
3. `DeleteQuestion` shows the plan. `App\Window\WindowDeleteQuestion` is the one with a window. The button that starts is enabled once the plan is finished and holds something.[^dialog]
4. The plan that was shown is the plan that is carried out, by a `Run`.[^engine]
5. The strip shows the run as it shows a content comparison. Each is a `ShownRun`.
6. At the end the folders the items were in are read once more, and the selection and the open folders are put back (`TransferredRows::readAgain()`).

| Class in `App\Folders\Deletion` | For |
|---|---|
| `Plan`, `Item`, `Frame` | What a selection comes to on each side: every file, link and folder that goes. A folder that goes holds its items inside it |
| `Task` | One item as a worker is handed it |
| `Removal` | Carries out one task for good, and finds an item that is still what the folders showed |
| `Gigs\DeleteItem` | The gig that carries out a task in a worker |
| `Run`, `Summary` | The run and its result line. Where it stands is a `Folders\Runs\Stage` |

`App\Workspace\Trash` is the system's trash as the app sees it: `isThere()` and `put($path)`. `App\Window\WindowTrash` reaches it through the toolkit, `WindowKit::trash()`.

# What goes

On each side that is chosen in the dialog:

- A selected file or link goes. A link goes by itself, and nothing where it leads.
- A selected folder stands for what is in it. When the folder is open and rows in it are selected too, only those rows are meant.
- A folder goes itself only when it is selected, or in a folder that stands for it, and nothing in it stays. A folder that keeps anything stays, whatever that is.
- What the filters hide beneath a selected folder stays, and the dialog says so, unless the user includes it. A folder with something hidden in it therefore stays.
- The file the Finder keeps in a folder is nothing by itself: it goes with a folder that goes, and keeps none.
- A folder that could not be read is not deleted, and its error is the reason.
- A selected folder that is not read yet is read first, and the count waits for it.

# Trash, or for good

The dialog has "Move to the Trash", checked until the user unchecks it, and the choice is remembered (`AppSettings::deletesToTrash()`). It is left out where the toolkit reaches no trash.

| | In the trash | For good |
|---|---|---|
| Where | In the app's own process, 25 items a turn of the loop | One task for a worker each, four at a time |
| A folder that goes | One move, with everything in it | Every file and link in it, then the folder, each folder after what is in it |
| Before each item | It must still be a file, a link or a folder as the folders showed, and a file must have the size and time it had | The same |
| A folder with something the folders did not show | Goes to the trash with it | Stays, and the thing is named |
| The item is gone already | Counts as done | Counts as done |
| Return in the dialog | Presses "Move to Trash" | Presses Cancel, as Escape does |

Whatever fails, the item is where it was and is reported with the reason. The others go on. Stop begins nothing more.

# Decisions

| Decision | Reason |
|---|---|
| The trash is chosen until the user says otherwise | A file lost is the worst fault the app can have |
| When the trash refuses an item, the item stays and the reason is shown. It is not deleted for good in its place | The user chose a deletion they can undo |
| A file is deleted only with the size and time the folders showed | The user agreed to delete what they were shown |
| A selected open folder goes when every row in it is selected with it | Select All and Delete would otherwise leave every open folder behind, empty |
| The folders are read again before the numbers are shown | A file made since the tab opened would go without a word |
| Delete waits while contents are compared, or files are copied or changed in another way, and holds those off while it runs | One operation at a time |
| Both sides are chosen when rows are selected on both. Each can be left out in the dialog | A row selected across both panes is on both sides |
| Command-Backspace | The system's own key for moving to the trash |

# What was seen

In the running app on the development Mac on 2026-12-27, on scratch folders:[^run]

- Command-Backspace on a file selected on the right opened the dialog, with "Right side: 1 file(s), 0 folder(s)" and "Move to the Trash" checked.
- Return pressed "Move to Trash". The file was in the user's Trash, the row showed it on the left only, and the strip read "Successfully moved 1 item to the Trash."
- The `trash` sketch moved a file and a folder of its own to the Trash, and showed the system's reason for a file that was not there.

Not seen with a hand on the keyboard or the mouse: the events were posted inside the process. Deleting for good, both sides at once, hidden items and Stop are covered by tests on real files, and were not driven in the window.

[^engine]: App\Folders\Deletion
[^service]: Deletions, with DeletionCounter, DeletionRun, DeleteQuestion and Trash beside it
[^dialog]: The dialog's view
[^run]: What was seen in the running app
