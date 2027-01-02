---
type: Reference
title: Project structure
description: Layout of CodeCompare — code, views, routes, config, binaries, tests, Composer hooks.
resource: ..
tags: [venusian, structure, layout, composer]
status: draft
generated: { by: claude/fable-5.2, at: 2026-12-26T00:00:00Z }
sources:
  - id: composer
    resource: ../composer.json
    title: composer.json autoload and scripts
  - id: providers
    resource: ../bootstrap/providers.php
    title: bootstrap/providers.php
  - id: computer-bin
    resource: ../computer
    title: computer
  - id: rocket-bin
    resource: ../rocket
    title: rocket
  - id: phpunit
    resource: ../phpunit.xml
    title: phpunit.xml
---

# Layout

| Path | Purpose |
|------|---------|
| [`app/`](../app) | App code, `App\` (PSR-4).[^composer] |
| `app/Providers/` | Service providers. [`AppServiceProvider`](../app/Providers/AppServiceProvider.php) listed in [`bootstrap/providers.php`](../bootstrap/providers.php).[^providers] It registers the others: `AppShellServiceProvider`, which sets the memory limit and binds Topside's `ToolkitShell` as the `ApplicationShell` when `main.presentation.mode` is `toolkit`, `CommandServiceProvider`, `LookServiceProvider` and `RecoveryServiceProvider`. |
| [`app/CodeCompare.php`](../app/CodeCompare.php) | The kernel: extends Topside's `WindowedMVCApplication`, which opens the main window and goes to the starting route. Named in [`bootstrap/main.php`](../bootstrap/main.php). |
| `app/Sessions/`, `app/Models/` | What the app remembers between runs: sessions and app settings as plain classes, over the models `StoredSession` and `StoredSetting`. See [workspace, sessions and commands](app/workspace-and-commands.md). |
| `app/Workspace/` | The open tabs and which is active, what the user does to them, the forms of the dialogs (`Forms/`), and the runs of the tabs. |
| `app/Folders/`, `app/Text/` | The engines. See the [folder engine](engines/folders.md) and [text documents](engines/text-documents.md). |
| `app/Gigs/` | What a worker is handed: one class for each kind of work. |
| `app/Drawing/` | The canvases of the compare views. See the [folder view](app/folder-view.md). |
| `app/Commands/` | Every user action as a command in one registry. `CommandServiceProvider` registers them and builds the menu bar from them with `CommandMenuBar`. |
| `app/Window/` | What reaches the app's window through Topside, for the layers that must not know a window: the menus made of the commands (`CommandMenus`, `CommandMenuBar`), the questions, clipboard and trash the workspace asks for (`WindowQuestions`, `WindowDialog` and the questions with a dialog: `WindowContentQuestion`, `WindowTransferQuestion`, `WindowDeleteQuestion`, `WindowFolderQuestion`, `WindowTextQuestion`, `WindowClipboard`, `WindowTrash`), the guard that asks before the window closes (`WindowGuard`), the appearance (`WindowLook`), where the window was left (`WindowPlaceKeeper`) and the settings window (`SettingsWindow`). The providers bind them. |
| `app/Views/` | What the Sharp views share and what can be tested without one: `Later` for work a view puts off, and `FolderKeys` and `TextKeys` for what the keys do, and `ListRows` for scrolling to a row of a list of widgets. |
| `app/Folders/Runs/` | What the runs on the worker pool share: `BatchedRun`, `ItemRun`, `Stage`, `Progress`. |
| `app/Main/Controllers/` | Controllers for navigation routes. [`HomeController`](../app/Main/Controllers/HomeController.php) renders `views.home.index`. |
| [`routes/navigation.php`](../routes/navigation.php) | Toolkit page routes: `/` goes to `HomeController@index`, and `/settings`, in a window of its own, to `SettingsController@index`. |
| [`resources/`](../resources) | Sharp templates: `views/` for pages, `components/` and `layouts/` for tags. Compiled into `storage/cache/sharp` (ignored). |
| `app/Runner/Sketches/` | [Sketches](sketches.md). Base [`Sketch`](../app/Runner/Sketches/Sketch.php) extends `Voyager\Sketches\Sketch`. |
| [`bootstrap/`](../bootstrap) | `app.php` builds the app; `providers.php` app providers; `cache/` discovery and config caches (ignored). |
| [`config/`](../config) | See [Configuration](configuration.md). |
| [`database/`](../database) | `migrations/` (`0001_01_01_000001_create_cache_table.php`: `cache` and `cache_locks` for the `database` cache store; `2026_12_26_000001` and `000002`: `sessions` and `app_settings`), run at boot since `use_database` is on; `database.sqlite` created by Composer hook, ignored. |
| [`storage/`](../storage) | Writable: `app/` (`private`, `public` disks), `framework/cache/data`, `logs/venusian.log`. |
| [`tests/`](../tests) | Pest, `Tests\`: `Unit/`, `Feature/`.[^phpunit] |
| `computer` | Console binary. |
| `rocket` | Sketch binary. |

No `stubs/` until `php computer stub:publish`; `make:*` then prefer those copies.

# Binaries

Both define `VENUSIAN_START`, require `vendor/autoload.php` and `bootstrap/app.php`, pass `ArgvInput` to the `RenderedInstance`:

- `computer` → `handleInquiry()` → console kernel: framework commands, `make:*`, `package:discover`, `probe`.[^computer-bin]
- `rocket` → `handleSketch()` → sketch kernel: one command per sketch, plus `probe`.[^rocket-bin]
- `codecompare` → requires `bootstrap/main.php`, which names `App\CodeCompare`, and calls `handleApplication()`: the windowed app. It replaces the skeleton's `main`.

# Autoload and Composer hooks

- `App\` → `app/`; dev `Tests\` → `tests/`.[^composer]
- `post-autoload-dump`: `Voyager\Core\ComposerScripts::postAutoloadDump` clears cached config, services, packages, signals; then `php computer package:discover` rebuilds `bootstrap/cache/packages.php` from `extra.venusian.providers` of installed packages.[^composer]
- Root `extra.venusian.dont-discover` lists packages to skip.[^composer]
- `composer.lock` is committed, as the lock of the `macos` recipe.

# Tests

`phpunit.xml` forces `APP_ENV=testing`, fails on an empty suite. No test here opens a window: what needs one is shown in a sketch. `tests/Unit` holds what needs no booted app; whatever boots one, through `Tests\Fixtures\StoredApp`, is under `tests/Feature`.

No test depends on a clock, on how fast or how busy the machine is, or on the order the tests run in. Time is moved by the test, with `ClockedLoop`. A changed file is one the test says has changed, with `FileWaiter`. What a view opens and draws is kept by `StandInWindow`. Trees and files are as large as the behaviour needs and no larger: how fast something is, is for a benchmark.

`tests/Feature/HelloWorldTest.php` runs `php rocket hello-world` in a child process, expects exit 0 and the greeting.[^phpunit]

[^composer]: composer.json autoload and scripts
[^providers]: bootstrap/providers.php
[^computer-bin]: computer
[^rocket-bin]: rocket
[^phpunit]: phpunit.xml
