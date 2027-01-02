---
type: Module
title: Folder view
description: The two-pane folder comparison on a canvas — how it is drawn, how folders are read off the main thread, what the pointer, the keys and the commands do, and the decisions behind them.
tags: [codecompare, folder-view, drawing, canvas, commands, workers]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: component
    resource: ../../resources/components/folder-view.sharp.php
    title: The FolderView component
  - id: drawing
    resource: ../../app/Drawing
    title: App\Drawing
  - id: workspace
    resource: ../../app/Workspace
    title: FolderBrowser, FolderReader, Viewport and FolderComparison
  - id: commands
    resource: ../../app/Commands/FolderCommands.php
    title: The folder commands
  - id: tests
    resource: ../../tests/Unit/Drawing
    title: Unit tests; also in tests/Feature/Workspace, tests/Feature/Commands, tests/Feature/FolderViewTest.php and tests/Feature/FolderComparisonTest.php
  - id: sketch
    resource: ../../app/Runner/Sketches/FolderView.php
    title: The folder-view sketch
---

# Using it

```
<FolderView :key="$tab->id" :tab="$tab" />
```

`$tab` is a workspace tab that holds a folder comparison. The component keeps only what the pointer is doing. The tree, the selection, the scroll position and the notice are the tab's, so a view built anew for the tab shows what the last one did.[^component]

# The parts

| Class | For |
|---|---|
| `Workspace\FolderReader` | Has workers read what the trees of shown tabs ask for |
| `Workspace\FolderBrowser` | What a click, a sweep, a key or a drop does to the tab, in rows and sides |
| `Workspace\Viewport` | Which rows are on screen, counted in rows |
| `Drawing\Sheet` | The surface, its painter, and one painting a turn of the loop at the most |
| `Drawing\FolderLayout`, `Place`, `Part` | Where everything is, and what is at a point |
| `Drawing\FolderScene`, `RowLook`, `CellLook`, `Mark`, `GutterMark` | What is shown at one moment, as plain values |
| `Drawing\FolderPainter`, `Shapes`, `Expander` | Draws a scene; the marks, from paths; what stands before a folder to open and close it |
| `Drawing\Lettering`, `Format`, `Palette` | Lines of text and cutting them; sizes, times and counts; colors from the config |
| `Commands\FolderCommands` | The commands, and which are in a row's context menu |
| `Folders\Tally` | Files, folders and bytes of some rows on one side; `FolderComparison::tallyOn()` gives the status bar's |

Comparing contents from this view is in [Compare Contents](compare-contents.md), and copying and moving in [copy and move](copy-and-move.md).

# How a change reaches the screen

1. Something changes the tab: a command, the browser or the reader. It calls `Workspace::touch()`, or changes the session.
2. The component hears it, and asks its sheet to draw and itself to render, both on the loop's next turn, however often it is asked.
3. The sheet asks for the picture. The scene of the rows on screen is made, compared with the scene last drawn, and only rows whose look differs are drawn and copied to the canvas. Scrolling, sorting and another size draw all of it.

A selection changed by the pointer or a key is drawn at once and announced 100 ms after it rests, because counting it and asking every command whether it is enabled costs time on a large tree. On fifty thousand rows, all selected, that is about 27 ms for the status bar's count (`Tally::ofFiles()`, both sides in one pass) and 8 ms for asking every folder command once. The selection keeps its list of rows until it changes or a row leaves the tree (`Tree::$departures`), and the toolbar makes its buttons once for a render.

# What a view puts off

A view renders once for many changes, counts once, and says that the selection changed a tenth of a second after it rests. Each of these is a piece of work put off for the loop under a name, in `App\Views\Later`: asked for again before it is done, it is done once. The text view puts off its blink and the next step of a drag past an edge the same way. The loop has a weak hold of the view, so work that is due after the view was let go of is not done.

# What the keys do

The system turns keys into editing commands and motions, and what each does in a view is in `App\Views\FolderKeys` and `App\Views\TextKeys`: a move of the current row or the caret through the browser, an edit through the editor, or a command of the app. They answer with a `KeyEffect`, from which the view knows whether to show the selection or the text again. They need no view and no window, and `tests/Feature/Views/KeysTest.php` holds them.

# What a view leaves behind

Nothing. Both compare views listen through `App\Workspace\Hearing`, which hands each listener a weak hold of the view and takes the listener away once the view is gone. When the view's tab is closed, or shows something else, the view stops listening, cancels what it had put off, and closes its sheets, which gives the painters' memory back. A painter stays with the painting service under its name, so `Drawing\Sheet` has it hold the sheet weakly: held fast, it kept every view that had ever painted for as long as the app was open.

# Reading

`FolderReader::follow($tab)` begins the tab's comparison and answers its tree from then on, until the tab closes. The component calls it when its canvas is attached. After that nothing has to be told to read: whoever opens a folder or refreshes calls `touch()`, and the reader takes the tree's `nextReads()`.[^workspace]

- Each side of a folder is one gig, `App\Gigs\ReadFolder`, on the framework's pool of worker threads. Four folders are read at a time.
- Listings go on the tree on the loop's next turn. The workspace is told at most every 50 ms.
- A folder no worker could read counts as one that could not be opened.
- A comparison with one folder still missing is not begun, and that pane says "Drop a folder here".
- `current($tab)` is the folder last asked for, for the status bar.

All four workers are started when a comparison begins, so that the first run of Compare Contents does not wait for them.

# Commands

All belong to folder tabs.[^commands] These change what is on disk: copying and moving, to the other side or to a folder, [Delete](delete.md), and Rename, Attributes, Touch, New Folder and Synchronize of the [file actions](file-actions.md). Each shows a dialog first, and changes nothing until the user agrees.

| Menu | Commands |
|---|---|
| Edit | Select All Rows (Primary+A), Select All Files (Primary+Shift+A), Select Left Side Only, Select Right Side Only, Invert Selection |
| View | Show All, Show Differences, Show Same (Primary+1, 2, 3), Ignore Unimportant Differences, Always Show Folders, Compare Files and Folder Structure, Only Compare Files, Open Folder, Close Folder, Open Subfolders, Close Subfolders, Expand All, Collapse All |
| Actions | Open, Compare Contents…, Copy to Left, Copy to Right, Move to Left…, Move to Right…, Delete… (Primary+Backspace), Next Difference and Previous Difference (Ctrl+Alt+Down and Up), Refresh (Primary+R), Refresh Selection, Stop, Swap Sides, Compare To…, Copy to Folder…, Move to Folder…, Rename…, Attributes…, Touch…, Exclude…, New Folder…, Copy Filename, Ignored, File Compare Report… |
| The menu of a row only | Open With ▸ Default Application, Other Application…, Show in Finder; Synchronize ▸ Update Right…, Update Left…, Update Both…, Mirror to Right…, Mirror to Left… |
| The toolbar only | The other ways to show differences, under [Diffs](toolbars.md) |

`Command` has two more parts for them: `checked`, which makes the menu item one with a check mark, and `beginsSection`, which draws a line above it. `App\Window\CommandMenus` connects the menus to the registry; a sketch that shows commands calls its `connect()` before the window opens. The bar above the paths is in [toolbars](toolbars.md).

# The look

Every color is named in `config/colors.php`, once for a light window and once for a dark one; see [settings and appearance](settings.md). `config/toolkits/<toolkit>.php` may give its own for any of them, with the text sizes, the width of the scroll bar, and the sizes and symbols of the toolbars; every toolkit's file has the same keys. `LookServiceProvider` puts the file of the toolkit in use at `config('toolkit')` and its colors over the app's. Rows are set in the `interface` font of `config/fonts.php`.

Escape in a path or in the filter field puts back what was there and gives the rows the keyboard.

# Decisions

| Decision | Reason |
|---|---|
| One canvas has both panes, the gutter and the headers | One list of rows and one scroll position; nothing to keep in step |
| The color spot is a file's whole mark, a square | A folder can have several statuses, and its mark has their colors |
| A row selected on either side is highlighted across both, and a right-click on it keeps the selection | Which side is selected still counts, for the commands and the status bar |
| The tab is named after the two folders when both have one name | The list on home still tells such sessions apart by their parents |
| Dates have English words, and the order and the clock of the system's region settings (`Format`, from the toolkit's `datePattern()`). A toolkit that does not say gives "Dec 28, 2026 at 2:05:46 PM" | The app is in English, and a date is read fastest in the order one is used to. "Today" follows the clock, and is put right when the row is next drawn |
| Kilobytes are 1,024 bytes, and nothing smaller has a unit of its own | A small size reads in KB too |
| A pair that is the same has a spot in the text color | It is the color of that status |
| Files that are the same add nothing to a folder's mark | "Only same files" is the plain folder |
| A file only the other side has adds nothing to this side's mark | Its purple is on that side |
| The selected text color is the default one, and the selection is gray while the rows have not the keyboard | The gray shows that the keys go elsewhere |
| Right opens a closed folder, else goes to the right side. Left closes an open folder, else goes from the right side to the left, else to the folder above | It joins moving between the sides with Finder's keys for folders |
| Closing a folder takes its rows out of the selection. When that empties it, the folder is selected | Commands must not act on rows that cannot be seen |
| Next Difference stops at a closed folder that holds one, and passes over an open folder | The files in an open one follow it |
| Open is enabled for one row, or for two files selected in different rows | What a double-click does, and two files in different rows are compared with each other |
| A link is not opened as text | It is compared as a link and may lead to a folder |
| Two dropped folders replace both sides. Anything but one or two folders is refused with a notice | Two folders are a new comparison. Nothing but a folder can be a side |
| A path that was typed and not accepted goes back when the field loses the keyboard | The field says which folder is compared |
| Return on an unchanged path refreshes | Something has to happen, and it reads the folder |
| A dragged header edge changes the column on its right, in both panes | The name takes what is left |
| In a narrow pane the name keeps 120 points and the last column goes first | A row without its name says nothing |
| Shift+Left and Shift+Right are taken by the rows and are not menu keys | In the menu they would be taken from the path fields |
| The command is named Select All Rows | The Edit menu has the toolkit's own Select All |
| While folders are read the status bar is one line, "Scanning…" with the folder | The counts are not final |

# What was measured

On the development Mac on 2026-12-26, with 50,020 visible rows, in the sketch's window:

| Case | Time |
|---|---|
| One frame while scrolling, 1165 by 669 points at scale 1 | 27 ms, 95 % under 30 ms |
| The same, 1685 by 796 points | 33 ms, 95 % under 36 ms |
| The two folders read, 100,000 files, all folders open | 4.1 s, the longest turn of the loop 65 ms |
| The rest after Command-A: the counts, and which commands are enabled | one turn of 177 ms |

Without a window, 1164 by 600 points at scale 2: 34 ms, of which the app's own part (scene and commands) is 1.4 ms. The rest is the painting library's, about 12 ms for an empty frame and 6 µs for each letter. It does not depend on the number of rows in the tree.

# What it waits on

- **Browse**, choosing a side of the comparison in a folder chooser, is not built. Topside has the chooser it needs.

[^component]: The FolderView component
[^workspace]: FolderBrowser, FolderReader, Viewport and FolderComparison
[^commands]: The folder commands
