<?php

return [
    /*
    |----------------------------------------------------------------------
    | Font Finders
    |----------------------------------------------------------------------
    |
    | A finder asks the system for a font this app names by family alone.
    | None is installed: every font below names its file.
    |
    */
    'finders' => [
        'default' => env('FONT_FINDER'),
        'drivers' => [],
    ],

    /*
    |----------------------------------------------------------------------
    | Font Paths
    |----------------------------------------------------------------------
    |
    | Folders searched, in order, for a font's file: the app's own first,
    | then the system's.
    |
    */
    'paths' => [
        storage_path('fonts'),
        PHP_OS_FAMILY === 'Darwin' ? '/System/Library/Fonts' : '/usr/share/fonts/truetype/dejavu',
    ],

    /*
    |----------------------------------------------------------------------
    | Fonts
    |----------------------------------------------------------------------
    |
    | 'code' is what compared text is set in: a fixed-pitch font every
    | machine of that system has. 'interface' is what a folder comparison's
    | rows are set in: the font of the system's own lists. 'numbers' is for
    | the small figures beside compared text.
    |
    */
    'fonts' => [
        'interface' => ['file' => PHP_OS_FAMILY === 'Darwin' ? 'SFNS.ttf' : 'DejaVuSans.ttf'],
        'code' => ['file' => PHP_OS_FAMILY === 'Darwin' ? 'Menlo.ttc' : 'DejaVuSansMono.ttf'],
        'numbers' => ['file' => PHP_OS_FAMILY === 'Darwin' ? 'Menlo.ttc' : 'DejaVuSansMono.ttf'],
    ],
];
