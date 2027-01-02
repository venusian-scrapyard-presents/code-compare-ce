---
type: Module
title: Workspace, commands and sessions
description: The part of the app between the engines and the views — stored sessions and settings, the open tabs, the command registry, and the menu bar made from it — with how a later stage adds to each, and the decisions behind them.
tags: [codecompare, workspace, commands, sessions, menus, storage]
status: draft
generated: { by: claude/opus-5.6, at: 2026-12-26T00:00:00Z }
sources:
  - id: sessions
    resource: ../../app/Sessions
    title: App\Sessions, over App\Models and database/migrations
  - id: workspace
    resource: ../../app/Workspace
    title: App\Workspace
  - id: commands
    resource: ../../app/Commands
    title: App\Commands
  - id: provider
    resource: ../../app/Providers/CommandServiceProvider.php
    title: CommandServiceProvider and CommandMenuBar
  - id: tests
    resource: ../../tests/Feature/CommandsTest.php
    title: Commands end to end; also in tests/Feature/Sessions, Workspace and Commands, and tests/Unit/Sessions
  - id: design
    resource: /design/application.md
    title: CodeCompare 0.12.0 application design
  - id: menus
    resource: ../../vendor/venusian/topside/src/Surface/Toolkits/Menus/MenuCoordinator.php
    title: Topside's menu coordinator
---

# Sessions

`App\Sessions` is what the app remembers. Nothing above it knows the models or tables.[^sessions]

| Class | For |
|---|---|
| `Session`, `SessionKind` | One comparison: two paths, settings, a name if the user gave one, when it was opened. `title()` is the name to show |
| `FolderSettings`, `Columns` | Comparison rules, filters, sort order, columns |
| `TextSettings`, `TextFilter` | Comparison rules and which rows are shown |
| `Sessions` | The list: `all()`, `recent()` of one kind, `remember()` (to the top), `update()` (settings, in place), `forget()` |
| `AppSettings` | Window frame, home panel width, appearance, last content comparison choices, the rules new text comparisons begin with, whether a deletion goes to the trash, whether backups are kept, recent folders |
| `WindowFrame`, `ContentCompareChoice` | Two of those. `WindowFrame` is where the main window was left and how large. The appearance is an `AppearanceChoice` |
| `SettingsCodec` | Settings objects to arrays and back, by their constructors' parameters |

```php
$session = app(Sessions::class)->recent()[0];
$settings = $session->settings;                 // FolderSettings
$tree = new Tree($session->left, $session->right, $settings->comparison, $settings->filters, $settings->sort);
```

A setting added to one of these classes is stored without another change, if its constructor parameter has a default and its type is a bool, an int, an enum, a `NameFilter` or another such class. A stored value that is missing or cannot be used is read as the default, so a remembered session always opens.

The tables are `sessions` and `app_settings`. `main.use_database` is on, so the application creates and migrates its database before the window opens.

# Workspace

`Workspace` is a singleton. It always has at least one tab.[^workspace]

| Call | Does |
|---|---|
| `$tabs`, `$active`, `tab($id)` | What is open |
| `textSession($left, $right)` | A session of two files by the rules new ones begin with. Every text comparison that is not a remembered one is made with it |
| `start($session)` | Opens it in the active tab when that shows home, otherwise in a new one |
| `openRow($folderTab, $row)` | Opens a file of a folder comparison as text, or goes to the tab that has it, on whichever sides. On a side without the file there is a new one |
| `recover($lost)`, `tabWith($left, $right)` | Opens a comparison with its [recovered text](recovery.md); the tab that compares two files |
| `folderTabOf($tab)`, `rowOf($tab)` | Where a text tab came from, its `Origin`, or null when that is gone |
| `changeSession($tab, $session)` | Other settings keep what was loaded. Another path begins a new comparison in the tab |
| `swapTexts($tab)` | Exchanges the two files of a text comparison. They are read again, and the tab is still its row's |
| `newTab()`, `activate()`, `next()`, `previous()`, `home()`, `close()` | The tab commands |
| `touch($tab)` | Says that something a view or a command depends on has changed, such as the selection |
| `onChange($listener)` | Hears a `Change` and its `Tab` after each change. Returns a closure that stops it |

A tab's `content` is `Home`, `FolderComparison` (`session`, `tree`, `selection`) or `TextComparison` (`session`, `editing`, `origin`). The tree and the text are null until a view has read them:

```php
$tab->content->load($tree);
$workspace->touch($tab);
```

## Adding a kind of tab

1. Add a case to `TabKind`, and a class that implements `Content`; it extends `Comparison` when it has a session.
2. When it has a session, add a `SessionKind`, its settings class and a named constructor on `Session`. The matches in `SessionKind`, `Sessions::session()` and `Workspace::comparison()` say where the kind is told apart.

# Commands

A `Command` has an id, a title, a group, what it does, and optionally a shortcut, the kind of tab it belongs to and when it is enabled. Its closures are given the workspace and find there what they act on, so an id is enough to run one.[^commands]

```php
new Command(
    id: 'folders.compare-contents', title: 'Compare Contents', group: Group::EDIT, tab: TabKind::FOLDERS,
    run: fn (Workspace $workspace) => $dialog->ask($workspace->active),
    enabled: fn (Workspace $workspace) => $workspace->active->content->selection?->isEmpty() === false,
);

$registry->isEnabled('folders.compare-contents');
$registry->run('folders.compare-contents');     // false when it was not enabled
```

A `Submenu` in the menu of a row stands for several commands, and opens to show them.

A stage puts its commands in a class like `TabCommands` and adds them to the `Registry` in `CommandServiceProvider`. The menu bar follows. A view that changes what a command depends on calls `Workspace::touch()`.

| Id | Shortcut | Enabled |
|---|---|---|
| `app.quit` | Primary+Q | Always. See [editing in the text view](text-editing-view.md) |
| `app.settings` | Primary+, | Always. See [settings](settings.md) |
| `tabs.new` | Primary+T | Always |
| `tabs.close` | Primary+W | Unless the only tab is home |
| `tabs.home` | Primary+Shift+Home | Unless home is showing |
| `tabs.next`, `tabs.previous` | Primary+Shift+], Primary+Shift+[ | With more than one tab |

# The menu bar

`CommandMenuBar` builds the bar, and `CommandMenus` a context menu, from the registry (see [the folder view](folder-view.md)). The bar is built from the registry over the one in `config/ui-toolkits.php`. `CommandServiceProvider` puts it in the config before the window opens, and gives the open window another when a change to the workspace makes the bar differ. One listener takes `MenuItemClicked` and runs the command with that id; an id that is no command is left alone.[^provider] The [toolbars](toolbars.md) of the views are made from the registry too, and run a command the same way.

# Decisions

| Decision | Reason |
|---|---|
| The bar is built whole at the window's layer, with the commands of the active tab's kind. No view adds commands through `menu()`, which the [design](/design/application.md) foresaw | All tabs share one view and one route, and the bar depends only on the workspace. One place then decides it, and a view does not import a higher layer |
| `CommandMenuBar` is in `App\Providers` | `App\Commands` may not import Topside |
| Sketches get no commands in their bar | Its keys would be taken from what the sketch shows |
| A command that would do nothing is disabled | The menus then show what can be done |
| New Tab, Close Tab and Home are under File; Next and Previous Tab under Window | It is where Mac apps have them |
| A session is stored when it starts, whenever its settings change, and when its tab closes or goes home | Quitting or a crash then loses nothing, and needs no hook of its own |
| Starting and leaving a session move it to the top; changing its settings does not | The list would otherwise move under a click on a filter |
| The list is ordered by a number that grows, not by time | A clock can be set back, and two sessions can start in one second |
| A session with an empty side is not remembered | There is nothing to open again |
| A file opened from a folder comparison is not remembered | It is found through its folder comparison, and each double-click would push another entry out |
| Each kind has its own limit of 20, and named sessions are not counted | Home lists both, and text comparisons must not push folder comparisons out of it. A named session was kept on purpose |
| Equal names with a farther parent that differs show as `old/…/src` | The nearest parent that differs tells them apart; the dots say that folders are left out |
| Opening a row that is already open goes to its tab, also when the files were opened by a drop or a recovery, or are in it the other way round. That tab is the row's from then on | Two tabs editing the same files would overwrite each other |
| New tabs open at the end. Closing a tab shows the folder comparison it was opened from, else the tab to its right, else the one to its left | After merging a file the next step is in the folder comparison |
| Next and Previous go around the ends | Usual for tabs |
| The folder mode is not stored | 0.12.0 has only one |
| Column widths are stored with the session only | Each comparison keeps its own widths |
| The text display filter has its own enum here | `App\Text` has none yet, and the text view remembers it |
| When storing fails, the change to the tabs stands, is announced, and the error is passed on | A full disk must not keep a tab from closing |

# What it waits on

- **Unsaved text.** `Workspace::close()` and `home()` close at once. The commands that close a tab, go home or quit ask through `Leaving` first; see [editing in the text view](/app/text-editing-view.md).

[^sessions]: App\Sessions, over App\Models and database/migrations
[^workspace]: App\Workspace
[^commands]: App\Commands
[^provider]: CommandServiceProvider and CommandMenuBar
