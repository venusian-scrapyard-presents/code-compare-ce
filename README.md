# CodeCompare Community Edition

A file and folder comparison app on [VenusianPHP](https://venusian.projectsaturnstudios.com/docs) 0.12 and Topside: drop two folders, compare their contents, open a pair side by side, merge, save.

This is the Community Edition: free software, published with its source. Anyone may use it, copy it, change it and pass it on, and whoever passes it on, changed or not, passes the source on with it under the same license.

## Requirements

- PHP 8.4 (ZTS) with the toolkit extensions for the toolkit in use: `ext-appkit`, `ext-avkit` and `ext-mindbrix` on macOS; `ext-raven` for the Raven toolkit.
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

## Where to read

The [`.okf/`](.okf/index.md) knowledge bundle holds what the app is, its design, its engines and what each view does. Start at [`.okf/index.md`](.okf/index.md).

## License

Copyright (C) 2026 Angel Gonzalez

CodeCompare Community Edition is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

CodeCompare Community Edition is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

The license is in [LICENSE](LICENSE), and at <https://www.gnu.org/licenses/>.
