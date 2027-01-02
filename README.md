# CodeCompare Community Edition

A file and folder comparison app on [VenusianPHP](https://venusian.projectsaturnstudios.com/docs) 0.12 and Topside: drop two folders, compare their contents, open a pair side by side, search, merge, save.

This is the Community Edition: free software, published with its source. Anyone may use it, copy it, change it and pass it on, and whoever passes it on, changed or not, passes the source on with it under the same license.

## Requirements

- PHP 8.4 or newer (ZTS) with `ext-parallel`, for the workers, and the extensions of the build in use: `ext-appkit` and `ext-mindbrix` on macOS; `ext-gtk` with `ext-vulkan` and `ext-blend2d`, or `ext-blend2d` alone, on Linux.
- `venusian/topside` and the `jovian/topside-*` packages checked out beside this app. `composer.json` takes them by path repository, so a change to one is live here.

## Running

From this folder, with the ZTS PHP:

```bash
php codecompare      # the app
php rocket list      # sketches, one per toolkit capability
php vendor/bin/pest  # tests
```

`.env` chooses the toolkit and the engines:

```dotenv
UI_TOOLKITS_DEFAULT_LIBRARY=appkit
DEFAULT_WINDOWING_ENGINE=appkit
DEFAULT_PAINTING_ENGINE=mindbrix
DEFAULT_IMAGES_ENGINE=mindbrix
```

## Builds

One source makes every build. What differs between them is a recipe: the packages in `composer.<recipe>.json` and the engines in `.env.<recipe>`.

| Recipe | Toolkit | Painter |
|---|---|---|
| `macos` | AppKit | Rasterizer |
| `linux-gtk-gpu` | GTK 4 | Vulkan |
| `linux-gtk-cpu` | GTK 4 | Blend2D |
| `linux-qt-gpu` | Qt 6 | Vulkan |
| `linux-qt-cpu` | Qt 6 | Blend2D |

```bash
php bin/recipe                  # the recipes, and the one in use
php bin/recipe linux-gtk-cpu    # use one
composer update
venusian build                  # the app, packaged
```

The app's shaders, for the Vulkan painter, are in `resources/shaders` with what they compile to beside them: run `php bin/shaders` after changing one. See [Releasing](.okf/playbooks/releasing.md).

## Where to read

The [`.okf/`](.okf/index.md) knowledge bundle holds what the app is, its design, its engines and what each view does. Start at [`.okf/index.md`](.okf/index.md).

## License

Copyright (C) 2026 Angel Gonzalez

CodeCompare Community Edition is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

CodeCompare Community Edition is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

The license is in [LICENSE](LICENSE), and at <https://www.gnu.org/licenses/>.
