---
type: Module
title: Settings and appearance
description: The settings window and its menu item, the choice of light, dark or the system's appearance, the two color sets, how a change of appearance reaches the windows and everything the app paints, and the setting for a backup before a save.
tags: [codecompare, settings, appearance, colors, windows, backups]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-27T00:00:00Z }
sources:
  - id: window
    resource: ../../app/Window/SettingsWindow.php
    title: SettingsWindow
  - id: look
    resource: ../../app/Window/WindowLook.php
    title: WindowLook, connected by LookServiceProvider
  - id: view
    resource: ../../resources/views/settings/index.sharp.php
    title: The settings view, at /settings
  - id: colors
    resource: ../../app/Drawing/ColorSets.php
    title: ColorSets, and Palette beside it
  - id: kit
    resource: ../../vendor/venusian/topside/.okf/toolkits/kit.md
    title: Topside's Kit, setAppearance() and shownAppearance()
  - id: tests
    resource: ../../tests/Feature/SettingsTest.php
    title: The settings without a window; also AppearanceTest, PaletteTest and WindowsTest under tests/Feature, and ColorSetsTest under tests/Unit
  - id: runs
    resource: the app on AppKit, driven from inside its own process on 2026-12-27 and captured from the window server
    title: Runs of the app
---

# The window

The command `app.settings` of `SettingsCommands`, "Settings…" with Primary+, , stands under About in the application menu, in the place of the standard item. It runs `SettingsWindow::open()`: a second window named `settings`, 640 by 420 points and not resizable, attached to the app's one Navigator and opened at the route `/settings`. While it is open the command brings it forward instead.[^window]

| Event | What follows |
|---|---|
| Its close button, or Primary+W in it | It closes, and the app goes on |
| The main window closes, or the app quits | It closes with the app |

The route has a menu bar of its own, the alias `settings`: the application menu, and File with Close Window. `CommandMenuBar::forSettings()` makes it. The commands on tabs are not in it, so their keys do nothing while the settings have the keyboard.

On the left is a sidebar of sections, each a row with a button and the chosen one marked, as home's sessions are; it has two, Appearance and Saving. On the right is what the chosen one holds. A choice holds as soon as it is made.[^view]

| Section | Holds |
|---|---|
| Appearance | Three choices: Light, Dark and System (auto) |
| Saving | A check box, *Keep a backup of a file before saving over it*, and under it the folder the backups are kept in |

# The setting

`AppSettings::appearance()` answers an `AppearanceChoice`: `DARK` when nothing is stored, as on a first launch, or something that is no choice. What is stored is the case's value, which is the value of the same case of Topside's `Appearance`. `App\Sessions` imports nothing of Topside; a test holds the two lists together.

`WindowLook::connect()` puts the choice in `ui-toolkits.window.appearance` once the database is there, which is before the main window opens.[^look][^tests]

# The backup before a save

`AppSettings::keepsBackups()` answers whether a file is kept as it was before a save replaces it: no when nothing is stored, or something that is not a yes. The check box stores it with `rememberKeepsBackups()`.

`TextSaver` asks for it at each save, so the box holds from the next save on, with no restart. The folder under the box is `Backups::$folder`, which `config/backups.php` gives. What is kept, and what happens when it cannot be, is in [editing in the text view](text-editing-view.md).[^tests]

# The colors

`config/colors.php` has two sets with the same names: the colors for a light window first, and under `dark` those for a dark one. A toolkit's `colors` in `config/toolkits/<toolkit>.php` are laid out the same way. `ColorSets` puts the two files together and answers the set for `LIGHT` or `DARK`.[^colors] A color that is added goes in both sets, and `PaletteTest` fails when one lacks it.

Once the app has started, `config('colors')` is the set in force alone, without `dark`. A Sharp view reads it there.

# How a change arrives

1. The user makes a choice, and `WindowLook::choose()` stores it and gives it to every open window. Or the system's appearance changes under a window that follows it.
2. The main window's `shownAppearance()` says what it is drawn as now. After a choice it is asked at once; otherwise `WindowAppearanceChanged` says so.[^kit]
3. `WindowLook` sets `config('colors')` to that set and hands it to the palette.
4. The palette tells whoever asked with `onChange()`. Every `Sheet` paints all of itself on the loop's next turn. The workspace view renders, with the toolbars and labels in it, and so do the dialogs of copying, deleting, synchronizing and the other file actions.

There is one `Palette` for the app, `Palette::configured()`. Painters keep it and ask it for each color as they draw, so no view makes its painters anew. `onChange()` does not keep who asked.

`HomeController` calls `WindowLook::follow()` before it renders, so that a window as the system is has the right colors in its first frame.

A new view that has colors from the config in its template, and is a page or a dialog of its own, says so when it is mounted:

```php
Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
```

# Decisions

| Decision | Reason |
|---|---|
| The palette changes, and the painters stay | A new text painter has a new ruler, by which every line would be measured again |
| The colors follow the main window | The settings window has only the toolkit's widgets |
| Primary+W closes the settings window | It would otherwise close a tab behind it |
| The app is dark until the user chooses otherwise | The owner's choice |
| Sketches are dark, whatever was chosen | They show what config says, and have a database of their own |
| A dark color has the hue of its light one | A status is known by it: red is newer, gray older, purple on one side only |

# What was looked at

On AppKit with the system dark:[^runs] the application menu; the settings window; home, a folder comparison with files selected with and without the keyboard, a text comparison and the dialog of Compare Contents in dark; home, the text comparison and the folder comparison in light; the folder comparison as the system was changed to light and back; the choice after a restart.

[^window]: SettingsWindow
[^look]: WindowLook, connected by LookServiceProvider
[^view]: The settings view, at /settings
[^colors]: ColorSets, and Palette beside it
[^kit]: Topside's Kit, setAppearance() and shownAppearance()
[^tests]: The settings without a window; also AppearanceTest, PaletteTest and WindowsTest under tests/Feature, and ColorSetsTest under tests/Unit
[^runs]: Runs of the app
