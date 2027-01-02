---
type: Design
title: CodeCompare 0.12.0 application design
description: How the app is put together for the 0.12.0 walk — its layers, namespaces, tabs, commands, the folder and text engines, background work, drawing, storage, tests, and the decisions behind them.
tags: [codecompare, design, architecture]
status: draft
generated: { by: claude/fable-5.2, at: 2026-12-28T00:00:00Z }
sources:
  - id: topside
    resource: ../../vendor/venusian/topside
    title: venusian/topside 0.12 (source and .okf)
  - id: framework
    resource: ../../vendor/venusian/framework/src/Voyager
    title: venusian/framework 0.12.2 (worker pools, gigs, sketches, models)
---

# What is being built

CodeCompare is a file comparison app for merging source code between two folders.

0.12.0 is finished when this walk works from start to end:

1. The app opens on a home screen.
2. Two folders are dragged in, and their comparison appears.
3. Select all, right-click, Compare Contents.
4. A dialog asks how to compare.
5. The comparison runs in the background and the rows update.
6. A double-click on a file opens the two versions side by side.
7. Differences are merged by copying across and by typing, and the file is saved.

This page says how the app is shaped to do it. What each view does is in the pages under [the application](/index.md).

# Mandates this design is checked against

1. **Toolkit features live in the toolkit.** The app reaches the screen only through Topside's contracts. What is missing is added to Topside and the toolkit packages, never worked around here.
2. **The framework's way.** Routes, controllers, Sharp views, service providers, config files, models, gigs and sketches are used as the framework provides them; `computer make:*` generates what it can.
3. **The window never waits.** Reading folders, comparing contents and aligning large files run off the interface.
4. **The domain is testable without a window.** Engines import nothing from the toolkit.
5. **Nothing half built.** A feature outside the walk is left out, not half built.

# Layers

| Layer | Namespace | Holds | May import |
|---|---|---|---|
| Domain | `App\Folders`, `App\Text`, `App\Sessions` | The engines and their data: plain classes and enums | Each other, though `App\Text` imports neither; the framework's contracts for the loop and the worker pools; for `App\Sessions`, its models |
| Work | `App\Gigs` | Gigs that run a piece of domain work in a worker | Domain |
| Workspace | `App\Workspace` | Open tabs, the active tab, what a command acts on, the runs of the tabs | Domain, Work, the loop's contracts |
| Commands | `App\Commands` | Every user action as a named command | Domain, Workspace |
| Drawing | `App\Drawing` | Canvas sheets and row painters | Domain (read only), Topside drawing and fonts |
| Window | `App\Window` | What the workspace and the commands need of a window: menus, questions, dialogs, clipboard, trash, appearance | Everything above, Topside |
| Views | `App\Views`, `resources/views`, `resources/components` | Sharp templates and their state, and what they share | Everything above |
| Shell | `App\Providers`, `App\Main\Controllers`, `routes/`, `config/` | Wiring | Everything above |

A lower layer never imports a higher one.

# Tabs and routes

- `/` renders the workspace: one view holding a tab strip and the active tab's content.
- A tab is one of three components: home, a folder comparison, a text comparison. Starting a comparison from home replaces home in that tab; a double-clicked file opens a new tab linked to its row.
- `App\Workspace\Workspace` is a singleton holding the tabs. Views read it; commands change it.
- Closing the last tab returns to home. One window in 0.12.0.
- Other routes are for pages that are not tabs: the settings, in a window of their own.

# Commands

Every action is a command: an id (`folders.compare-contents`), a title, a shortcut, whether it is enabled for the current tab and selection, and what it does.

- The menu bar, each view's toolbar and each context menu are built from the same commands, so a key, a button and a menu item always agree.
- Menu and toolbar mail carry the id; one listener looks the command up and runs it.
- The bar is built whole at the window's layer from the commands that belong to the active tab's kind, and built again when the workspace changes. All tabs share one view and one route, so no view adds commands through `menu()`.[^topside]

# Folder comparison

| Piece | Does |
|---|---|
| `Folders\Listing` | Reads one folder level: names, kinds, sizes, times. Run in a worker, one level at a time, as a folder is opened |
| `Folders\Pairing` | Pairs the entries of two levels |
| `Folders\QuickTests` | Size, time (2 second tolerance) and attribute tests on a pair |
| `Folders\Status` | The status of a pair, in a fixed order of precedence, and a folder's status set from the counts beneath it |
| `Folders\Tree` | The paired tree, and the flat list of visible rows the view draws |
| `Folders\Filters` | Display filter and name filter |
| `Folders\Selection` | Selected rows, per side |
| `Folders\Transfers`, `Deletion`, `Alterations`, `Sync` | What changes the disk: copying and moving, deleting, renaming and the like, making two sides alike. Each is a plan the user agrees to, carried out by a run |

The tree is the model. The view draws its visible rows and nothing else, so a very large tree costs what is on screen. More is in [the folder engine](/engines/folders.md).

# Content comparison

- `Folders\Contents\Method` is an enum: `CRC`, `BINARY`, `RULES`.
- Each file pair is one gig (`App\Gigs\CompareContents`) submitted to the framework's thread worker pool (`thread-workers`), which returns a promise.[^framework]
- `Folders\Contents\Run` owns one run: the queue of pairs, how many are in flight, progress, and cancelling. Results are applied to the tree on the loop, and the view repaints.
- A rules-based comparison is the text engine below with no view. The folder run and the text view therefore cannot disagree.

More is in [content comparison](/engines/content-comparison.md).

# Text comparison

| Piece | Does |
|---|---|
| `Text\Document` | A file as lines: encoding found and kept, line endings kept, edits applied |
| `Text\Keeping` | Where the lines are: a private copy of the text, blocks of it read on demand, and the ranges edits make |
| `Text\Importance` | Which characters count |
| `Text\Alignment\*` | One class per mode: standard, patience, Myers, unaligned, behind one interface |
| `Text\Inline` | Differences inside a pair of lines, by character and by word |
| `Text\Comparison` | The rows both panes share, each with its state, held as runs |
| `Text\Editing\History` | One undo history for both sides, alignment changes included |
| `Text\Editing\CopyAcross` | Copy to the other side, row by row |
| `Text\Saving` | Writes a side back in its encoding and line endings |
| `Text\Reporting` | Writes what differs between pairs of files to a web page or a text file |

- Aligning two files runs in a worker, which hands rows over as it finds them; typing never re-aligns, and only the edited rows are compared again, at once.
- A text comparison opened from a folder row reports its result back to that row.

More is in [text documents](/engines/text-documents.md), [text alignment](/engines/text-alignment.md) and [text editing](/engines/text-editing.md).

# Drawing

- Both compare views are canvases. A view owns a `Drawing\Sheet`: a surface, a painter from the configured painting engine, and a repaint only when what shows has changed. The surface is a `ShaderSurface`: the Mindbrix painter draws on the canvas itself with Rasterizer's Metal renderer, which draws the whole of what it is handed, so every frame is the whole scene and a painter answers a scene that is the same as the last with nothing.
- Text is set in the `code` font from `config/fonts.php` and measured by Topside's text service.[^topside]
- Every color comes from `config/colors.php`, with each toolkit's look in `config/toolkits/<toolkit>.php` and the same keys in every file. There is a set for a light window and one for a dark window.
- The accent colors (the selection, the stripe, the folder marks, a pressed toolbar button, the thumbnail's mark and home) take their hue from the blue of the app's icon, in both sets.
- Home, path bars, the toolbar, the dialogs and the status bar are ordinary widgets.

# Storage

- SQLite through the framework's models (`use_database` on): remembered sessions (kind, both paths, settings, last opened) and app settings (the last compare method, the appearance, where the window was left, home's divider, whether a deletion goes to the trash, whether backups are kept).
- Comparison results are never stored; a session re-reads its folders when opened.

# Tests and sketches

| Kind | Where | Proves |
|---|---|---|
| Unit tests | `tests/Unit`, Pest | The engines, on fixture folders and files under `tests/Fixtures` |
| Feature tests | `tests/Feature`, Pest | Commands and gigs end to end, with no window |
| Toolkit sketches | `app/Runner/Sketches`, `rocket` | One toolkit capability each, live |
| The walk | the running app | Each step, seen in the app's own window |

No test in this app opens a window.

# Decisions

| # | Decision | Why |
|---|---|---|
| D1 | Compare views are canvas-drawn | Gap rows, hatching, gutters and inline colors need drawing; one list of rows keeps both panes in step with no scroll syncing; it looks the same on every toolkit |
| D2 | One list of rows serves both panes, in both views | The panes can never drift apart |
| D3 | Two lines are equal when their text is equal; a hash only finds candidates | With a hash alone, a collision would hide a difference |
| D4 | Standard alignment is the default, with patience, Myers and unaligned selectable | The others are published algorithms and cheap to offer |
| D5 | Letter case is important by default | `$Foo` and `$foo` are different code |
| D6 | A file whose contents could not be read is "could not be compared", never "same" | A match recorded because size and time agree would be a false answer |
| D7 | A save writes a temporary file beside the target and renames it over, keeping the file's encoding, line endings and permissions | Common practice: the file is never half written |
| D8 | Sessions live in SQLite | The framework's way |
| D9 | AppKit is the toolkit the walk is proven on; GTK 4 follows, for Linux | macOS is where the app is used first |
| D10 | There is no limit to the length of a text file that is opened | Lines are read on demand and rows are runs, so memory does not go by the length |

# Rules that guard an answer or the user's work

- Lines are equal by their text; a hash only finds candidates.
- Letter case is important by default.
- UTF-8 is validated over the whole file.
- A side with bytes that could not be decoded is read-only until an encoding is chosen.
- Long lines are not broken into pieces; what is compared and drawn of a very long line is limited instead.
- A file's size and time are checked again right before it is saved, and the user is asked when it changed on disk.
- A save writes beside the file and renames over it, keeping permissions.
- A file that could not be read is "could not be compared", never a match.
- A file that changed during its comparison has its result discarded.

Left for later, because they change how the app looks or feels: mirroring the left gutter by default; aligning inside a line by words before characters; a background on inline differences; re-aligning a section when the caret leaves it; a minimum mark height in the thumbnail; indentation as important for some file types; converting pasted line endings; tooltips that name a row's status; extra shortcuts.

# Outside 0.12.0

Three-way merge, remote and archive locations, printing, table, hex and picture comparison, grammar editing, source control commands, a second window.

[^topside]: venusian/topside 0.12 (source and .okf)
[^framework]: venusian/framework 0.12.2 (worker pools, gigs, sketches, models)
