---
type: Concept
title: Sketches
description: The execution unit of a Venusian app. php rocket <name> boots a sketch, calls loop() every frame until STOP, shuts down once.
resource: ../app/Runner/Sketches
tags: [venusian, voyager, sketches, rocket, loop]
status: draft
generated: { by: claude/opus-5.5, at: 2026-09-30T00:00:00Z }
sources:
  - id: hello-world
    resource: ../app/Runner/Sketches/HelloWorld.php
    title: HelloWorld sketch
  - id: base-sketch
    resource: ../app/Runner/Sketches/Sketch.php
    title: App base Sketch class
  - id: bootstrap
    resource: ../bootstrap/app.php
    title: withSketches paths
  - id: rocket-bin
    resource: ../rocket
    title: rocket
  - id: toolkit-sketch
    resource: ../app/Runner/Sketches/ToolkitSketch.php
    title: ToolkitSketch
  - id: config
    resource: ../config/sketches.php
    title: config/sketches.php
---

# What a sketch is

Arduino-shaped unit: `boot()` once, `loop(array $mail = []): SketchLoopResult` every frame, `shutdown()` once. App sketches live in [`app/Runner/Sketches/`](../app/Runner/Sketches), extend app base [`Sketch`](../app/Runner/Sketches/Sketch.php) → `Voyager\Sketches\Sketch` (console IO: `info()`, `line()`, …).[^base-sketch]

[`HelloWorld`](../app/Runner/Sketches/HelloWorld.php) prints `Hello, world.`, returns `SketchLoopResult::STOP` on first frame.[^hello-world]

# Toolkit sketches

[`ToolkitSketch`](../app/Runner/Sketches/ToolkitSketch.php) is the base of a sketch that shows one Sharp view in a toolkit window. A subclass names its `view()`, and may give `props()`, `title()` and `size()`. `boot()` runs the windowed kernel's own bootstrappers in its order, opens the shell's window and renders the view. `loop()` passes the loop's mail on to signals, which is how the view's handlers hear it. Closing the window ends the sketch, and `shutdown()` lets go in the kernel's order.[^toolkit-sketch]

A view with a canvas keeps a [`CanvasPicture`](../app/Runner/Sketches/Drawing/CanvasPicture.php): the canvas's surface and its painter, painting only when `draw()` is called.

| Sketch | Shows |
|---|---|
| `canvas-keys` | A canvas's keyboard focus, keys, text and editing commands |
| `canvas-pointer` | A canvas's pointer events, cursors and tooltips |
| `choose-folder` | Folders and files chosen in an open panel |
| `clipboard` | Text copied to the clipboard, and what is on it pasted |
| `context-menu` | A menu opened at a point of a canvas |
| `dialog` | A dialog that holds a view, with a radio group, and what it answered |
| `file-drop` | Files and folders dropped on a window, and on two panels in it |
| `folder-view` | The app's [folder comparison](app/folder-view.md) on a workspace tab, with its commands in the menus |
| `scroll-bars` | Scroll bars beside a canvas, and two scroll views that follow each other |
| `tabs` | Tabs that open, close, refuse to close, carry a mark and are reordered by dragging |
| `text-view` | The app's [text comparison](app/text-view.md) on a workspace tab, with its commands in the menus |
| `trash` | Files of the sketch's own moved to the system's trash |

## canvas-keys

A text input above, a canvas in the middle, a button and a checkbox below, and lines that name what the canvas was last given.

| A person does | Sees |
|---|---|
| clicks the canvas, or presses the button | the border turns blue and thick, a caret appears, "Canvas focus: yes" |
| presses Tab in the text input, then Tab and Shift-Tab in the canvas | the focus goes into the canvas and out of it |
| holds Shift and an arrow | the key "with shift", then "repeat", and the command `select left` |
| types Option-E then E (US layout), or uses any dead key or input method | one accented character, and the count going up by one |
| presses Option-Left, Command-Backspace, Control-A | the command and its motion. Deleting backwards is the only command the text obeys |
| ticks "The canvas takes Tab" and presses Tab in the canvas | the command `tab`, and the focus stays; Control-Tab still leaves |

Text still being composed is not drawn, and an input method's candidates open at the canvas's corner.

## canvas-pointer

One canvas: three regions along the top, three cut-off labels under them, a list of two hundred rows, and a red dot where the button last was. Three lines below name the last button, the last move and the last scroll.

| A person does | Sees |
|---|---|
| clicks three times quickly; clicks holding Shift | "Button" counts to click 3; it ends "with shift" |
| presses on the canvas, drags past its edge or out of the window, and lets go there | "Pointer" goes on changing and says "(outside the canvas)"; "Button" reports the release there. The dot follows the pointer off the edge and comes back with it |
| moves over "Text", the gray column edge and "Not allowed" | the I-beam, the left-right arrows, the not-allowed sign, and the arrow everywhere else |
| rests the pointer on a cut-off label, then on the next | each one's whole text, after the system's delay |
| scrolls with a wheel, then with a trackpad | the list moves; "Scroll" says lines, then points |
| rests the pointer on a row after scrolling | the text of the row that is there now |
| makes the window larger | the cursors and tooltips are still where the regions, labels and rows are drawn |

## choose-folder

Three buttons, a line that says how the last panel ended, and a list of what was chosen in it.

| A person does | Sees |
|---|---|
| presses "Choose a folder" | a panel on the window, in which files are grayed out and only one folder can be selected |
| picks a folder | "1 chosen." and its path, marked "Folder" |
| presses "Choose folders" and picks several with Command or Shift | how many, and each path, numbered |
| presses "Choose a file or a folder", and picks one, then the other | "File" or "Folder", as it is |
| cancels a panel, or presses Escape | "The panel was cancelled: nothing was chosen.", and an empty list |

## clipboard

Two buttons, a text field with a button of its own, and what was pasted last. The clipboard is touched only as a button is pressed.

| A person does | Sees |
|---|---|
| presses "Copy the time", then pastes in another application | the time, which the sketch also names |
| types in the field, presses "Copy the field", then pastes elsewhere | the same text, accents included |
| copies several lines in another application, then presses "Paste" | the lines, and how many characters |
| copies a picture, then presses "Paste" | "There is no text on the clipboard." |

Whether macOS asks first when "Paste" is pressed is for a person to see. It is announced for a later macOS than 15.4, where `defaults write <bundle id> EnablePasteboardPrivacyDeveloperPreview -bool yes` turns it on.

## trash

The path of a folder the sketch made under the temporary folder, three buttons, a line that says what the trash answered, and the names left in the folder.

| A person does | Sees |
|---|---|
| presses "Move the next one to the Trash" | the first name leaves the list, and is in the Trash in the Finder, where Put Back returns it |
| goes on until the folder among them is moved | the folder is in the Trash with the file inside it |
| presses "Move one that is not there" | the system's reason, and the list as it was |

## context-menu

A canvas of numbered rows, and a line under it that says what was chosen last.

| A person does | Sees |
|---|---|
| clicks a row with the secondary button | the row turns blue, and a menu opens with its corner at the pointer: "Open row 3" for that row, "Not available" grayed out, a line, "Marked" |
| moves down the menu and lets go, or clicks, on the first item | "Chosen: Open row 3.", and the row is no longer blue |
| holds the secondary button, moves to an item and lets go there | the same |
| chooses "Marked", then opens the row's menu again | an orange bar at the row's left, and a check mark beside "Marked". Choosing it again takes both away |
| clicks "Not available" | nothing is chosen |
| presses Escape, or clicks outside the menu | "The menu on row 3 closed with nothing chosen." |
| opens a menu near the bottom of the screen | the whole menu is on the screen |

## dialog

A button, lines that say what was answered last, and a count of seconds. The dialog has three ways to compare with a line that explains the one selected, two checkboxes, a name, Cancel and Start.

| A person does | Sees |
|---|---|
| presses "How to compare…" | a sheet over the window, as large as what it holds, with the caret in the name |
| chooses each way in turn | one selected at a time, and the line under them changes |
| ticks "Look in the folders inside", then unticks it | "Hidden folders too" can be ticked, then not |
| types a name and presses Return, or presses "Start" | the sheet goes, and the window has the way, both boxes and the name |
| opens it again | what was answered last |
| presses Escape in the name, or "Cancel" | the sheet goes, "The dialog was cancelled: nothing changed.", and the lines stay |
| clicks the window's button while the sheet is open | nothing |
| watches the seconds while the sheet is open | they go on |

## file-drop

A window whose whole content accepts files, with two panels side by side that each accept their own. The line at the top names what a drag is over, how many items it carries and where, counted from that corner. A checkbox turns the right panel's accepting off, and a list under it shows what was dropped last.

| A person does | Sees |
|---|---|
| drags two folders from the Finder over the window, beside the panels | the background turns blue and the line says "2 items over the window"; the drag's badge says 2 |
| goes on over a panel | the panel turns blue in the window's place, and the position starts again from its corner |
| leaves the window, or presses Escape | the blue goes |
| drops two folders and a file on the left panel | three numbered paths in the order the Finder gave them, each marked "Folder" or "File", "dropped on the left panel" and how many the drag carried |
| unticks the box and drags over the right panel | the window turns blue, not the panel, and takes the drop |
| drags from the Finder with nothing else going on in the window | the blue follows without delay |

Only a person's mouse makes a real drag.

## folder-view

```bash
php rocket folder-view                  # two small folders made for it, with every quick-test status
php rocket folder-view <left> <right>   # two folders of yours
php rocket folder-view --large          # 50,020 rows, all open
```

The view of the app itself, until its home screen and tab strip exist. It begins on a tab of the workspace, and follows the workspace when another tab is active. What it makes is under the system's temporary folder and goes when the sketch ends; `--large` takes some seconds to make and to remove 100,000 files. Its sessions are kept in memory and do not reach the app's list.

| A person does | Sees |
|---|---|
| waits a moment after it opens | "Scanning…" with a folder, the rows, then counts and bytes under each pane |
| clicks a name, then in the gutter; holds Shift, then Command | one side blue, then both; a range; one row more or less. The spot left of a name keeps its color |
| presses on a name and sweeps down, then across the gutter | the rows passed over, then the same rows on both sides |
| double-clicks a folder, or clicks its triangle | it opens on both sides |
| double-clicks `composer.json` | a page with the two paths, which a text comparison takes the place of later. Command-W goes back, and the rows are where they were |
| presses the arrows, Page Down, End, Return; types `rea` | the row moves, and the list with it; Return opens; `README.md` |
| presses Command-A and clicks a row with the secondary button | every row stays blue, and the menu opens at the pointer |
| presses Command-2, Command-1; Control-Option-Down to the end | differences only, all; the next difference each time, then a line that says there are no more |
| rests the pointer on the long name, and on `private` on the right | the whole name; why the folder could not be opened |
| clicks a header twice, drags the edge between two | the order and its arrow; both panes' columns change together |
| types another path over one of the two, and presses Return | a new comparison. Tab instead puts the old path back |
| drags a folder from the Finder over a pane and drops it | the pane turns blue, and that side is the folder |
| scrolls `--large` with a wheel, a trackpad and the bar | both panes move as one |

## scroll-bars

A canvas of ten thousand numbered rows with a scroll bar beside it, of which only the rows that show are drawn. Under it a line that names the first visible row and the bar's value, maximum and page, counted in rows; a button; a ruler 4,000 points long on a canvas of its own, over a horizontal bar that counts in points; and two scroll views of sixty lines.

| A person does | Sees |
|---|---|
| drags the vertical thumb, slowly and then to each end | the rows follow while the button is down; row 1 is at the top and row 10,000 at the bottom |
| clicks in the track above and below the thumb | one page each way, or a jump, as "Click in the scroll bar to" is set for the system |
| scrolls over the rows with a wheel, then with a trackpad | the rows move, by whole lines or smoothly, and the line and the thumb follow |
| presses "Keep ten rows", then "Bring back ten thousand rows" | an empty track that takes no clicks, then the thumb again |
| drags the horizontal thumb, or scrolls over the ruler | the marks move along, up to 4000 |
| scrolls the left list, then the right | the other follows, and neither jumps back |
| makes the window larger | the page grows and the maximum shrinks in the line, and the ruler's thumb gets longer |

## tabs

A "New Tab" button, a bar of tabs over their pages, and a line under them that says what was asked last. Each page has a text field and a checkbox "Changed". "Always open" has no close button, and "Locked" refuses to close until the second checkbox on its page is ticked.

| A person does | Sees |
|---|---|
| types in a tab's field, then opens, closes, selects and drags other tabs, and comes back | the text as it was typed |
| ticks "Changed", then unticks it | a dot at the tab's right end, then none |
| presses the close button of "Locked" | "Refused: Locked stays until its box is ticked.", and the tab stays |
| ticks "This tab may close" on its page, and presses it again | "Closed: Locked.", and the next tab's page |
| presses a tab and drags it along the bar | it turns paler and takes each place the pointer passes; let go, the line names the new order |
| rests the pointer on the tab with the cut-off title | the whole title |
| presses "New Tab" a dozen times | the tabs get narrower together, then the bar scrolls and the new tab is in sight |
| turns a wheel or swipes sideways over the full bar, or drags a tab to its edge | the bar moves along, and every tab can be reached |
| makes the window narrower and wider | the tabs share the room, and the selected one stays in sight |
| changes the system to dark and back | the selected tab stands out in both |

## text-view

```bash
php rocket text-view                  # two small files made for it, with every kind of row
php rocket text-view <left> <right>   # two files of yours
php rocket text-view --large          # 20,000 lines on each side
```

The view of the app itself. What it makes is under the system's temporary folder and goes when the sketch ends, and its sessions are kept in memory. Typing, copying across and saving work as in the app, on the files it was given: with files of yours, a save writes to them.

| A person does | Sees |
|---|---|
| waits a moment after it opens | the strip "Reading and comparing the files…", then the first difference three rows below the top, with a frame around its row on both sides |
| clicks in a line, then on the other side; types nothing | the caret there, blinking; "Ln", "Col" and how the row differs in the status bar |
| double-clicks a word and drags on; holds Shift and clicks | whole words, then to the click |
| presses in a gutter and drags; clicks another row holding Command; double-clicks beside a bracket | rows, more rows, the whole section |
| drags a selection past the lower edge and holds it there, then further out | the text goes on scrolling, faster |
| scrolls with a wheel, a trackpad and each bar, down and sideways | both sides move as one |
| presses Option-Down again and again, then Control-Option-Down | section after section is selected, then the caret at each piece that differs; at the end a line that says there are no more |
| presses Command-2, clicks a bar with a count, clicks it again, then Command-1 | the differences only; the hidden lines under the bar; without them; everything |
| chooses Show Context, Visible Whitespace and Ignore Unimportant Differences under View | three lines around each difference; dots, arrows and line endings; the blue rows gone white |
| drags the strip between the two sides | the paths above and the bars below follow |
| presses and drags in the thumbnail | the text goes there; the triangle and the outline follow |
| clicks the thumbnail with the secondary button and chooses Allow Scrolling | one point for each line, and a bar beside it |
| presses Control-Shift-Right, then F6 | the caret goes over to the other side at the same height |
| drops a file on a side, or presses "Open…" above it | that file is compared there |

# Frames

Runner rides the app event loop. Frame rate: `sketches.refresh_rate` Hz (`SKETCH_REFRESH_RATE`, 60; below 1 clamps to 1). A sketch overriding `refreshRate(): ?float` with non-null sets it for its run; the key is re-read each frame, so a sketch can retune itself.[^config]

`$mail` = loop mail delivered since the last frame, `[]` when none. `CONTINUE` → next frame; `STOP` → exit 0. SIGINT → 130, SIGTERM → 143. `shutdown()` runs once in every case, a throw from `boot()` or `loop()` included.

# Running

```bash
php rocket list          # every sketch, plus probe
php rocket hello-world
```

`rocket` → `RenderedInstance::handleSketch()` → sketch kernel, one command per sketch.[^rocket-bin] Sketch names are not `computer` commands.

# Discovery

- Path: `bootstrap/app.php` passes `app/Runner/Sketches` to `withSketches()`; every concrete sketch class there registers.[^bootstrap]
- Name: `#[Voyager\Contracts\Sketches\Attributes\Sketch('name')]` when present, else kebab-case of class basename (`HelloWorld` → `hello-world`). Duplicate names throw.
- Elsewhere: list the class in `load` in [`config/sketches.php`](../config/sketches.php), or add its path to `withSketches()`.[^config]

# Related

- [Creating a sketch](playbooks/creating-a-sketch.md)
- [Configuration](configuration.md)

[^hello-world]: HelloWorld sketch
[^base-sketch]: App base Sketch class
[^toolkit-sketch]: ToolkitSketch
[^bootstrap]: withSketches paths
[^rocket-bin]: rocket
[^config]: config/sketches.php
