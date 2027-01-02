---
okf_version: '0.2'
---

# CodeCompare

Knowledge bundle for **CodeCompare**, a file and folder comparison app on `venusian/framework` 0.12 and Topside. Start with the overview, then the design.

* [Overview](overview.md) - what the app is, its license, the 0.12.0 walk, how to run it.

# Design

* [Design](design/) - how the app is put together.

# Engines

* [Folder engine](engines/folders.md) - `App\Folders`: listing, pairing, quick tests, status, the tree and its visible rows, filters, sorting, selection.
* [Text documents and lines](engines/text-documents.md) - `App\Text`: reading and writing a file, importance, comparing two lines, line identity for alignment.
* [Text alignment](engines/text-alignment.md) - `App\Text\Alignment`: standard, patience, Myers and unaligned modes, the rows of a comparison, differences inside a row.
* [Text editing, merging and saving](engines/text-editing.md) - `App\Text\Editing`, `App\Text\Saving`: typing, copying across, undo, aligning again and saving.
* [Content comparison](engines/content-comparison.md) - `App\Folders\Contents`, `App\Gigs`: one pair compared by a method, and the run on the worker pool.

# The application

* [Project structure](structure.md) - layout, binaries, autoload, Composer hooks.
* [Configuration](configuration.md) - `config/*.php` over the packages' defaults; `.env` keys.
* [Sketches](sketches.md) - `php rocket <sketch>` boots a sketch, calls `loop()` every frame until `STOP`.
* [Shell and home](app/shell-and-home.md) - the workspace view at `/`: the tab strip over each tab's content, and home with its recent sessions and drop zone.
* [Text view](app/text-view.md) - the text comparison on a canvas: rows, gutter, inline differences, caret and selection, thumbnail, and its commands.
* [Editing in the text view](app/text-editing-view.md) - typing, copying across, undo, saving, the questions about unsaved text and files changed on disk, the line details and the info bars.
* [Find, Go to Line and Rules](app/find-and-rules.md) - searching the texts and replacing, going to a line, and how two texts are compared.
* [Recovery of unsaved text](app/recovery.md) - the records written while text is edited, what is left of them however the app ends, and the offer on home at the next start.
* [Compare Contents](app/compare-contents.md) - the command, its dialog with the selection's counts, the run with progress and Stop, and what the rows show afterward.
* [Delete](app/delete.md) - deleting the selection on one side or both: the plan the user agrees to, the system's trash or for good, which folders stay.
* [The file actions](app/file-actions.md) - what the menu of a row does besides opening, comparing, copying between the sides and deleting: opening outside, renaming, attributes, times, reports, synchronizing.
* [Copy and move](app/copy-and-move.md) - copying and moving the selection to the other side: the plan the user agrees to, how a file is written so that it is never partial, what a stop or a kill leaves.
* [Folder view](app/folder-view.md) - `App\Drawing`, the folder view component and its commands: two panes drawn on a canvas from the folder engine, with selection, keys, scrolling, a context menu, path bars and a status bar.
* [Toolbars](app/toolbars.md) - the bar of each view made of the commands: what every button does or says it does not do, its menus, the name filter field, the icons.
* [Workspace, sessions and commands](app/workspace-and-commands.md) - `App\Sessions`, `App\Workspace`, `App\Commands`: what the app remembers, the open tabs, every action as a command, and the menu bar built from them.
* [Settings and appearance](app/settings.md) - the settings window, light, dark or the system's appearance, the two color sets, and how a change reaches what the app paints.

# Playbooks

* [Playbooks](playbooks/) - step-by-step procedures for this app.
