---
type: Application
title: CodeCompare Community Edition
description: A file and folder comparison app on venusian/framework 0.12 and Topside, free software under the GNU General Public License; 0.12.0 is one walk from two dropped folders to a saved merge.
resource: ../composer.json
tags: [codecompare, venusian, topside, application]
status: draft
generated: { by: claude/fable-5.2, at: 2026-12-28T00:00:00Z }
sources:
  - id: composer
    resource: ../composer.json
    title: composer.json
  - id: kernel
    resource: ../app/CodeCompare.php
    title: App\CodeCompare
  - id: env-example
    resource: ../.env.example
    title: .env.example
  - id: license
    resource: ../LICENSE
    title: GNU General Public License, version 3
---

# What this is

CodeCompare compares two folders and merges the files in them. It is made for the daily work of merging source code: see what differs between two trees, open a pair of files side by side, take over what should be taken over, and save.

This is the Community Edition, the one that is published with its source. It is free software under the GNU General Public License, version 3 or any later version: anyone may use it, copy it, change it and pass it on, and whoever passes it on supplies the source under the same license.[^license] Its package is `venusian-scrapyard-presents/code-compare-ce`, its id `com.projectsaturnstudios.codecompare-ce`, and the app calls itself CodeCompare CE.[^composer][^env-example]

# 0.12.0

Finished means this walk works from start to end:

1. The app opens on a home screen.
2. Two folders are dragged in, and their comparison appears.
3. Select all, right-click, Compare Contents.
4. A dialog asks how to compare.
5. The comparison runs in the background and the rows update.
6. A double-click on a file opens the two versions side by side.
7. Differences are merged by copying across and by typing, and the file is saved.

How it is built is in the [design](/design/application.md).

# What it stands on

| Package | For | Comes from |
|---|---|---|
| `venusian/framework` `^0.12.2` | The application, console, worker pools, models, sketches | Packagist |
| `venusian/topside` `^0.12.3` | Windows, the toolkit contracts, Sharp views, drawing, fonts, input | path repository `../../venusian/topside` |
| `jovian/topside-appkit` `^0.12.1` | The AppKit toolkit, the toolkit the walk is proven on | path repository |
| `jovian/topside-mindbrix` `^0.12.0` | The painter for canvases | path repository |

These are the packages of the macOS build. A Linux build has `jovian/topside-gtk` and `jovian/topside-blend2d` in place of the last two, and `jovian/topside-vulkan` where a GPU paints; [Releasing](/playbooks/releasing.md) says how a build is chosen.

Topside and the toolkit packages come by path repository and are linked into `vendor/`, so a change to one is live here without publishing it.[^composer]

# Running

Through a ZTS PHP that has `ext-parallel` and the toolkit extensions, from the app's folder:

```bash
php codecompare          # the app: opens the main window at /
php rocket list          # sketches
php computer list        # console
php vendor/bin/pest      # tests
```

- `App\CodeCompare` extends Topside's `WindowedMVCApplication`; the toolkit shell is bound when `main.presentation.mode` is `toolkit`.[^kernel]
- `.env` chooses the toolkit and engines: `UI_TOOLKITS_DEFAULT_LIBRARY=appkit`, `DEFAULT_WINDOWING_ENGINE=appkit`, `DEFAULT_PAINTING_ENGINE=mindbrix`, `DEFAULT_IMAGES_ENGINE=mindbrix`.[^env-example]

# See also

- [Application design](design/application.md)
- [Project structure](structure.md)
- [Configuration](configuration.md)

[^composer]: composer.json
[^kernel]: App\CodeCompare
[^env-example]: .env.example
[^license]: GNU General Public License, version 3
