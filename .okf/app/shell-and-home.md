---
type: Module
title: The workspace view and home
description: What the window shows when the app starts — the tab strip over the active tab's content, and home, with its session list, drop zone and the question about a folder that is gone — how each follows the workspace, and the decisions behind them.
tags: [codecompare, home, tabs, sessions, drop, shell]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: view
    resource: ../../resources/views/home/index.sharp.php
    title: The workspace view, at /
  - id: home
    resource: ../../resources/components/home-view.sharp.php
    title: The HomeView component
  - id: browser
    resource: ../../app/Workspace/HomeBrowser.php
    title: HomeBrowser, over Home and MissingFolder
  - id: commands
    resource: ../../app/Commands/HomeCommands.php
    title: The commands on home
  - id: tests
    resource: ../../tests/Feature/WorkspaceViewTest.php
    title: The views without a window; also HomeBrowserTest, HomeCommandsTest and HomeListTest under tests/Feature
  - id: runs
    resource: the app on AppKit, driven from inside its own process on 2026-12-26
    title: Runs of the app
---

# The workspace view

`/` renders one `<TabView>` with a `<Tab>` for each workspace tab, keyed by the tab's id.[^view] It holds nothing itself:

| A person | The view calls |
|---|---|
| selects a tab | `Workspace::activate()` |
| presses a tab's close control | the command `tabs.close` on that tab, which is what Close Tab runs on the active one |
| drags a tab | `Workspace::reorder()` |

It hears every change to the workspace and renders at once, so what a tab held is off the screen before anything else is heard from it. A change of kind `UPDATED` renders it only when the strip or a home looks different: a comparison renders itself, many times a second while it is read.

What a tab shows:

| Tab | Content |
|---|---|
| `HOME` | `<HomeView>` |
| `FOLDERS` | `<FolderView>` |
| `TEXT` | `<TextView>` |

The changed mark is `Tab::isChanged()`: the tab holds text that is not saved.

# Home

`HomeView` shows `Home`, the tab's content, which has the session that was chosen, the notice and the folder that is asked about. `HomeBrowser` does what the user does to it:[^browser]

| Call | Does |
|---|---|
| `shown()` | The session the summary tells about: the chosen one, else the last used |
| `choose($key)` | Chooses a session, and opens the one that is chosen already |
| `openShown()`, `forgetShown()`, `openEmpty()`, `openEmptyText()` | What four of the commands run |
| `drop($paths)` | Two folders or two files are compared, one folder goes left, anything else is refused with a line |
| `retry($path)`, `cancel()` | Answer for a folder that is gone |

The list comes from `Workspace::recent()`, which reads the database once for each change. It has folder and text comparisons, the last used first. A text comparison whose file is gone opens, and its pane says so.

Above the drop zone home offers the unsaved text that an earlier run left behind, and says when some could not be read: see [recovery](recovery.md).

| Command | Shortcut | Enabled |
|---|---|---|
| `home.folder-compare`, `home.text-compare` | | On home. Each begins a comparison with nothing in it, whose folders or files are chosen there |
| `home.open-session` | Return, as the default button *Open* | With a session, while no folder is asked about |
| `home.next-session`, `home.previous-session` | Down, Up | The same |
| `home.forget-session` | Backspace | The same |

# Commands on a tab that is not active

A command made with `onAnyTab` can be given a tab: `$registry->run('tabs.close', $tab)`. Its closures get the workspace and that tab. Any other command throws when it is given a tab that is not the active one. The question about unsaved text is asked there, where the menu and the close control both pass; see [editing in the text view](/app/text-editing-view.md).

# When the menu bar is built

Whether Open Session is enabled depends on the database, so `CommandServiceProvider` connects the menus when the framework has said that `ProvisionDatabase` is done, and no longer as it boots. That is before the window opens. A test's `StoredApp` goes the same way.

# Decisions

| Decision | Reason |
|---|---|
| The folder question is a panel on home, with the path, Retry and Cancel | It is asked where the session was chosen, and the list stays in reach |
| Both folders are looked at before a session opens, and home stays until they are there | The question about a folder that is gone is asked on home. A folder that goes later is told of in its pane |
| One file alone is refused | Files are compared two at a time. Only a folder goes to a side by itself |
| The warning about one folder inside the other is the comparison's notice, and leaves with the next click | It needs no answer |
| The list and the rest of home are the two sides of a divider, which opens a fifth of the way across and is remembered where it is left, between a tenth and six tenths (`AppSettings::homePanelShare()`) | The width of the list is the user's to set, and it is kept |
| A session is a row with a button in a view that scrolls both ways, named by the last parts of its two paths; the whole paths are its tooltip and stand below the well once it is clicked | A name is never cut, and a long one is scrolled to |
| The arrows choose a session and never open one. They stop at the ends of the list, and begin at its first or last row when none is chosen | A key held down must not open a comparison |
| A session chosen with the arrows is scrolled to; one that is clicked stays where it is | The second click of a double-click falls where the first did |
| The first click on a session has home tell about it and marks its row; the next one opens it | A button has no double-click |
| The ground of home, the panel and the well where folders are dropped each have a color of their own, `home`, `home-panel` and `home-well`, and the chosen row `home-chosen` | Plain white and plain black were hard on the eye |
| Another order of the sessions is another list, by its key | The toolkit's list keeps the row that was marked, whatever is in it now |
| The folder view's name, its painter and its canvas path have the tab's id | Several can be open at once |
| The rows take the keyboard when their tab becomes active, also because another closed | The next key is meant for them |

# The window's place

`App\Window\WindowPlaceKeeper` puts the stored `WindowFrame` in `ui-toolkits.window` before the window opens, and stores a new one half a second after the window was moved or resized, or as the app ends. When the display it was on is gone, the toolkit moves it to one that is there. A window that fills a display of its own keeps the place it had before.

# What it waits on

- **Where the divider opens.** `<SplitView>` on AppKit opens within some tens of points of the position it is given: at a fifth of 1,200 points it stood at 200 in one run and at 260 in another. Dragging it works, and where it is left is kept.

[^view]: The workspace view, at /
[^browser]: HomeBrowser, over Home and MissingFolder
