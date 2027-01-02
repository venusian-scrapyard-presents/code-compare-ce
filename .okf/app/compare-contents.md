---
type: Module
title: Compare Contents in the app
description: The command, the dialog that counts the selection while it is open, the run on the worker pool, and how its progress, results and failures reach the folder view.
tags: [codecompare, folder-view, content-compare, dialogs, workers]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: service
    resource: ../../app/Workspace/ContentCompare.php
    title: ContentCompare, with ContentRun, SelectionCounter and ContentQuestion beside it
  - id: dialog
    resource: ../../resources/components/compare-contents.sharp.php
    title: The dialog's view
  - id: tests
    resource: ../../tests/Feature/Workspace/ContentCompareTest.php
    title: Without a window; also SelectionCounterTest, SelectionCountTest, SummaryLineTest and tests/Feature/CompareContentsViewTest.php
---

# The way through

1. `folders.compare-contents` calls `ContentCompare::ask($tab)`. It is enabled when a pair of files is selected, or a folder on both sides that holds something or is not read, and no files are being copied or moved.[^service]
2. A `SelectionCounter` starts, and `ContentQuestion` opens the dialog. `App\Window\WindowContentQuestion` is the one with a window.[^dialog]
3. Start answers with a `ContentAnswer`: the method, and whether hidden rows are included. The method is remembered.
4. `ContentCompare::start()` makes a [`Run`](/engines/content-comparison.md) and shows it on the tab's `FolderComparison` as a `ContentRun`.
5. Each batch of results is told to `onProgress()` listeners. The folder view draws the rows that changed and its strip.
6. At the end rows that a filter now hides leave the selection, and the workspace is told.

| Class | For |
|---|---|
| `Folders\SelectionCount` | One count of what a selection stands for, some rows at a time |
| `Workspace\SelectionCounter` | Counts while the loop turns, has unread folders read, and counts again as they arrive. What it shares with [copy and move](copy-and-move.md) is in `Counter` |
| `Workspace\ContentRun` | A run as it is shown: its line, what remains, its errors. The strip takes any `ShownRun` |

# What is shown

- **The strip** above the status bar, one for each run: the bar, the current file, how many remain, the errors and Stop. At the end the line of `Summary::line()` stands there until another run begins.
- **The gutter**: three dots while a pair is with a worker, then the result. Its tooltip has the method, the result and any reason.
- **The errors** button lists the last twelve pairs that could not be compared, with the reasons.
- **Stop**, in the Actions menu and the context menu, stops reading and every run of the tab. The strip's button stops its own run.

# Decisions

| Decision | Reason |
|---|---|
| Only the beginning and the end of a run go through `Workspace::touch()` | It rebuilds the menu bar and counts the selection, which is too much for every batch |
| The status bar's counts wait for the end of a run | The same |
| Counts are of what the run would cover, so they change with the checkbox | They then say what Start will do |
| The filters part is there only when something beneath a selected folder is hidden | With nothing hidden there is nothing to include. A folder with a `.DS_Store` has something hidden |
| Selected folders that only one side has are read for the count | Their files are part of the selection. They are not read otherwise |
| Folders asked for by the dialog are still read after Cancel | The tree cannot give up some reads and keep others |
| `AppSettings::lastContentMethod()` is null before the first choice | The dialog then offers rules-based, while `ContentCompareChoice` still has binary as its default |
| No command of the menu bar runs while the dialog is open | The bar can be reached over a sheet |
| A run ends when its tab closes or shows something else | Nobody would see it |
| Closing the tab, going home, quitting and closing the window ask first, with how many pairs are left: Stop, Cancel (`Workspace\Leaving`). The other runs are asked about the same way | Closing the tab ends the run. The others lose the same |
| The run goes on while the question is open, and it is asked before the one about unsaved text | A Cancel then finds the run and every text as they were |

# What it waits on

- **Stopping a pair under way.** The framework's pool cannot stop a gig, so after Stop up to four pairs are still compared to their end and thrown away. Quitting ends them with the app, which does not wait for them: they only read.

[^service]: ContentCompare, with ContentRun, SelectionCounter and ContentQuestion beside it
[^dialog]: The dialog's view
