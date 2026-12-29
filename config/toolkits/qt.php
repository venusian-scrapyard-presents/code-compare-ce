<?php

/*
|--------------------------------------------------------------------------
| CodeCompare on Qt
|--------------------------------------------------------------------------
|
| How the app looks on this toolkit. The file for the toolkit in use is read
| as the app starts (App\Providers\LookServiceProvider). Every toolkit's file
| has the same keys.
|
| 'colors': this toolkit's own color for any of those in config/colors.php.
| One left out is the app's. Those for a dark window are under 'dark'.
|
| 'text': the size in points of the text in the compare views, by the name
| of its font in config/fonts.php.
|
| 'sheet': what the compare views are painted on. 'canvas' has the painter
| draw on the toolkit's canvas itself; 'pixels' has it paint a picture on a
| thread of its own, which the toolkit then shows, for a toolkit that has no
| canvas a painter could draw on.
|
| 'scroll-bar': how wide the toolkit's scroll bar is, in points, so that what
| is above a list can line up with it.
|
| 'toolbar': the height of a button of the toolbars, the least width of one,
| and the size of its label's text, in points.
|
| 'symbols': the toolkit's own name for each icon of the toolbars, by what the
| icon is for in App\Commands\Toolbar. These are icons the themes of GNOME and KDE both have.
| 'menu' is the arrow that opens a menu. One left out is a button with its label alone.
| An icon that has a color of its own takes it from 'symbol-<name>' in
| config/colors.php.
|
*/

return [
    'colors' => [
        // What Qt's own style calls text, base and a selection in a window without the keyboard.
        'text' => '#2E3436',
        'window' => '#FFFFFF',
        'selection-unfocused' => '#D8D8D8',
        'header' => '#F6F5F4',
        'header-line' => '#CDC7C2',

        // The same in its dark appearance.
        'dark' => [
            'text' => '#EEEEEC',
            'window' => '#2D2D2D',
            'selection-unfocused' => '#4A4A4A',
            'header' => '#353535',
            'header-line' => '#1B1B1B',
        ],
    ],

    'text' => [
        'interface' => 12.5,
        'code' => 12.0,
        'numbers' => 7.0,
    ],

    'sheet' => 'pixels',

    'scroll-bar' => 14,

    'toolbar' => [
        'height' => 46,
        'width' => 46,
        'text' => 10,
    ],

    'symbols' => [
        'home' => 'go-home-symbolic',
        'sessions' => 'folder-symbolic',
        'all' => 'view-grid-symbolic',
        'differences' => 'dialog-warning-symbolic',
        'same' => 'object-select-symbolic',
        'context' => 'format-justify-left-symbolic',
        'structure-always' => 'folder-open-symbolic',
        'structure' => 'format-indent-more-symbolic',
        'structure-files' => 'text-x-generic-symbolic',
        'structure-ignored' => 'view-list-symbolic',
        'minor' => 'format-text-strikethrough-symbolic',
        'rules' => 'preferences-other-symbolic',
        'format' => 'document-properties-symbolic',
        'copy' => 'edit-copy-symbolic',
        'copy-left' => 'go-previous-symbolic',
        'copy-right' => 'go-next-symbolic',
        'edit' => 'document-edit-symbolic',
        'expand' => 'list-add-symbolic',
        'collapse' => 'list-remove-symbolic',
        'select' => 'edit-select-all-symbolic',
        'files' => 'view-paged-symbolic',
        'refresh' => 'view-refresh-symbolic',
        'swap' => 'object-flip-horizontal-symbolic',
        'stop' => 'process-stop-symbolic',
        'filters' => 'system-search-symbolic',
        'peek' => 'view-reveal-symbolic',
        'next' => 'go-down-symbolic',
        'previous' => 'go-up-symbolic',
        'menu' => 'pan-down-symbolic',
    ],
];
