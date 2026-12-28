---
type: Reference
title: Configuration
description: config/*.php layered over the framework's own config, and the .env keys they read.
resource: ../config
tags: [venusian, configuration, env, config]
status: draft
generated: { by: claude/fable-5.2, at: 2026-12-26T00:00:00Z }
sources:
  - id: config-app
    resource: ../config/app.php
    title: config/app.php
  - id: env-example
    resource: ../.env.example
    title: .env.example
---

# Layering

Framework ships a default for every file below. At boot each app file is merged over the framework's file of the same name: top-level keys replace; `cache.stores`, `database.connections`, `filesystems.disks`, `logging.channels`, `queue.connections`, `broadcasting.connections`, and `io-pools` `event_loop` / `pool_waiters` / `promise_engines` / `pool_workers` merge one level deeper, so an app adds a store or channel without restating the rest. A file deleted from `config/` falls back to the framework's whole. `->dontMergeFrameworkConfiguration()` on the instance turns layering off.

The framework's files below are its 0.12 defaults as the skeleton shipped them, so every setting is visible to edit.

| File | Covers |
|------|--------|
| [`app.php`](../config/app.php) | name, id (`APP_ID`, reverse-DNS: bundle identifier, GTK application id, Qt desktop file name; the toolkit drivers read it and a packaged build writes the same value), env, cipher, key, previous keys, providers.[^config-app] |
| `broadcasting.php` | Broadcast connections: pusher, reverb, redis, log, null. |
| `cache.php` | Stores: array, database, file, memcached, redis; key prefix. |
| `concurrency.php` | Concurrency driver and pool. |
| `database.php` | sqlite, mysql, mariadb, pgsql, sqlsrv; redis; neo4j. |
| `filesystems.php` | Disks: local, public, s3. |
| `hashing.php` | bcrypt / argon. |
| `http.php` | Async driver: auto, curl, pcurl. |
| `io-pools.php` | Event loop pace and mail handler, waiter backend, promise engine, process/thread workers. |
| `logging.php` | Channels: stack, single, daily, stderr, syslog, errorlog, null. |
| `queue.php` | Connections, batching, failed jobs. |
| [`recovery.php`](../config/recovery.php) | The app's own: the folder for unsaved text and how often it is written. See [recovery](app/recovery.md). |
| `sketches.php` | `refresh_rate`, extra sketch `load` — see [Sketches](sketches.md). |
| `workflows.php` | Workflow runtime. |

Timezone: `app.timezone` when set, else UTC.

# Topside and the toolkit packages

Each package merges its own config at boot, so the app keeps only the files it changes. `php computer vendor:publish --tag=surface-config` copies all of them in; a copy left unedited would go on overriding its package's defaults after the package changes, so the others were removed.

| File | Why the app keeps it |
|------|----------------------|
| [`ui-toolkits.php`](../config/ui-toolkits.php) | The main window's title and size, the starting route `/`, and the menu bar. Its `appearance` is replaced by the one chosen in the [settings](app/settings.md). The toolkit comes from `UI_TOOLKITS_DEFAULT_LIBRARY`. |
| [`main.presentation.php`](../config/main.presentation.php) | `mode` (`toolkit`) and the starting resolution. |
| [`main.php`](../config/main.php) | The window's title, the app's version, whether the database is used, and `runtime_memory_limit` (`RUNTIME_MEMORY_LIMIT`, 2G unless set), which `App\Providers\AppShellServiceProvider` gives PHP as its providers register, before anything of the app is made. |
| [`fonts.php`](../config/fonts.php) | The system font folder as a font path, and `code`, the fixed-pitch font compared text is set in (Menlo on macOS, DejaVu Sans Mono on Linux), named by file because no font finder is installed. |

Left to the packages: `windowing`, `window-stages`, `painting`, `images`, `input`, `media`, `muxing`, `displays`, and each library's own settings.

# Environment

`.env.example` ships every key the configs read that an app commonly sets: `APP_*`, `LOG_*`, `DB_CONNECTION` (sqlite; commented mysql block), `CACHE_STORE`, `QUEUE_CONNECTION`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK`, `REDIS_*`, `NEO4J_*`, `IO_POOLS_WAITER_BACKEND`, `IO_POOLS_PROCESS_WORKERS`, `HTTP_ASYNC_DRIVER`, `CONCURRENCY_DRIVER`, `SKETCH_REFRESH_RATE`, and for the window: `APP_VERSION`, `RUNTIME_MEMORY_LIMIT`, `UI_TOOLKITS_DEFAULT_LIBRARY`, `DEFAULT_WINDOWING_ENGINE`, `DEFAULT_PAINTING_ENGINE`, `DEFAULT_IMAGES_ENGINE`, `MEDIA_PLAYER`. Everything else falls back to config defaults. `null` / `(null)` read as PHP `null`.[^env-example]

`APP_KEY`: `base64:` + 32 random bytes, written by `post-create-project-cmd` when empty. 0.12 has no `key:generate`. Encryption needs it.[^config-app]

[^config-app]: config/app.php
[^env-example]: .env.example
