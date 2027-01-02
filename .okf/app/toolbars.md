---
type: Module
title: Toolbars
description: The bar of icons over labels in the folder view and the text view — how it is made of the commands, what each button does or says it does not do, the menus under Structure, Diffs and Copy, the name filter field, and the icons.
tags: [codecompare, toolbar, commands, folder-view, text-view, filters]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: description
    resource: ../../app/Commands/Toolbar.php
    title: Toolbar and BarButton, with UnavailableCommands beside them
  - id: component
    resource: ../../resources/components/command-bar.sharp.php
    title: The CommandBar component
  - id: look
    resource: ../../config/toolkits/appkit.php
    title: Symbols and sizes on AppKit
  - id: tests
    resource: ../../tests/Feature/Commands/ToolbarTest.php
    title: The bars without a window; also tests/Feature/ToolbarViewTest.php
---

# The parts

| Part | For |
|---|---|
| `Commands\Toolbar` | Which buttons a kind of tab has, in which order and sections: `sections($kind)`, and `trailing($kind)` for the right end |
| `Commands\BarButton` | One button at one moment: key, command, label, symbol, hint, enabled, pressed, menu |
| `Commands\UnavailableCommands` | What the bars offer and the app does not do |
| `<CommandBar :tab="$tab">` | Draws the bar of either view. What a view puts in it stands before the buttons at the right end |

A button runs the command with its id through `CommandMenus::run()`, as a menu item does. It is enabled exactly when its command is, and pressed while its command is checked.[^description]

# The buttons

**Folder view:** Home, Sessions ▾ | All, Diffs ▾, Same | Structure ▾ | Minor, Rules, Copy, Expand, Collapse, Select, Files, Refresh, Swap, Stop, and at the right "Filters:" with its field, Filters, Peek.

**Text view:** Home, Sessions ▾ | All, Diffs, Same, Context, Minor | Rules, Format ▾, Copy, Edit | Next Section, Prev Section, Swap, Reload.

These have nothing behind them, and show one alert, "Rules is not available yet." with OK:

| View | Buttons | Choices in a menu |
|---|---|---|
| Folders | Sessions, Rules, Filters, Peek | Ignore Folder Structure |
| Text | Sessions, Format | |

Each is a command. One that comes to do something moves to the commands of its kind under the same id, and the bar stays as it is.

# The menus

- **Structure** opens its menu wherever it is clicked. It is named after the way that is on: All, Structure or Files. The three ways are in the View menu too. What each shows is in the [folder engine](/engines/folders.md).
- **Diffs** shows the differences; its arrow lists the other ways, and the button is pressed while any of them is on. Newer and orphans are told by side; a pair that differs without either side being newer is in none of the choices of one side:

| Choice | Same | Left newer | Right newer | Different | Only left | Only right |
|---|---|---|---|---|---|---|
| Show Differences | | ✓ | ✓ | ✓ | ✓ | ✓ |
| Show Differences but No Orphans | | ✓ | ✓ | ✓ | | |
| Show No Orphans | ✓ | ✓ | ✓ | ✓ | | |
| Show Orphans | | | | | ✓ | ✓ |
| Show Left Newer | | ✓ | | | | |
| Show Left Newer and Left Orphans | | ✓ | | | ✓ | |
| Show Left Orphans | | | | | ✓ | |
| Show Right Newer | | | ✓ | | | |
| Show Right Newer and Right Orphans | | | ✓ | | | ✓ |
| Show Right Orphans | | | | | | ✓ |

- **Rules** in the text view asks [how the texts are compared](find-and-rules.md).
- **Swap** in the text view exchanges the two files. Unsaved text is asked about first, and then both are read again in the encodings they had. The tab still belongs to the row of the folder comparison it was opened from.
- **Copy** in the folder view copies away from the side that is selected, and its icon points there. With both sides selected it opens a menu of the two.
- An arrow without a menu, at Sessions and Format, does what its button does.

# The name filter

The field shows the session's filter as a person types it, `NameFilter::typed()`. Return applies it, and the field then says it as it was understood. Leaving the field puts back the filter that is on, as a path field does. The arrow beside it lists `*.*` and the filters of the remembered folder comparisons.

`.DS_Store` is left out unless it is named, and the field does not say so: its hint does. `*.*;.DS_Store` compares those files too.

# The look

`config/toolkits/<toolkit>.php` names the toolkit's own symbol for each icon under `symbols`, and the sizes under `toolbar`. An icon with no symbol leaves a button with its label. The red of the not-equal sign and of Stop is `symbol-differences` and `symbol-stop` in `config/colors.php`.[^look]

In a window too narrow for one line, the buttons go on to a second one. The filter field and the two buttons at the right stay where they are.

# Decisions

| Decision | Reason |
|---|---|
| A pressed button is a button on a colored ground, not a toggle button | A toggle button turns itself over when it is clicked, and All stays on when it is clicked again |
| The arrow is a button of its own | The toolkit has no button with a menu |
| The filter field is a text input with an arrow, not a combo box | On AppKit a combo box does not report a choice from its list; seen on 2026-12-26 |
| The filter field shows `*.*` and leaves out `.DS_Store` | The exclusion has to be visible, so the hint says it |

# What it waits on

- **Accessibility.** A pressed button does not tell a screen reader that it is on.

[^description]: Toolbar and BarButton, with UnavailableCommands beside them
[^look]: Symbols and sizes on AppKit
