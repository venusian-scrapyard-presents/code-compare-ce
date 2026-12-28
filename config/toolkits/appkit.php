<?php

/*
|--------------------------------------------------------------------------
| CodeCompare on AppKit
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
| of its font in config/fonts.php. The interface font at 13 points is what
| macOS sets its lists in.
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
| icon is for in App\Commands\Toolbar. These are symbols macOS has. 'menu' is
| the arrow that opens a menu. One left out is a button with its label alone.
| An icon that has a color of its own takes it from 'symbol-<name>' in
| config/colors.php.
|
*/

return [
    'colors' => [
        // What macOS calls label, window and unemphasized selection in its light appearance.
        'text' => '#000000',
        'window' => '#FFFFFF',
        'selection-unfocused' => '#DCDCDC',
        'header' => '#F6F6F6',
        'header-line' => '#D1D1D1',

        // The same in its dark appearance.
        'dark' => [
            'text' => '#E4E4E4',
            'window' => '#1E1E1E',
            'selection-unfocused' => '#464646',
            'header' => '#2A2A2A',
            'header-line' => '#4A4A4A',
        ],
    ],

    'text' => [
        'interface' => 13.0,
        'code' => 12.0,
        'numbers' => 7.0,
    ],

    'sheet' => 'canvas',

    'scroll-bar' => 16,

    'toolbar' => [
        'height' => 42,
        'width' => 42,
        'text' => 10,
    ],

    'symbols' => [
        'home' => 'house',
        'sessions' => 'folder',
        'all' => 'asterisk',
        'differences' => 'notequal',
        'same' => 'equal',
        'context' => 'text.alignleft',
        'structure-always' => 'folder.fill',
        'structure' => 'list.bullet.indent',
        'structure-files' => 'doc',
        'structure-ignored' => 'list.bullet',
        'minor' => 'alternatingcurrent',
        'rules' => 'checklist',
        'format' => 'doc.text',
        'copy' => 'arrow.left.arrow.right',
        'copy-left' => 'arrowshape.left',
        'copy-right' => 'arrowshape.right',
        'edit' => 'pencil',
        'expand' => 'rectangle.expand.vertical',
        'collapse' => 'rectangle.compress.vertical',
        'select' => 'checkmark.rectangle.stack',
        'files' => 'doc.on.doc',
        'refresh' => 'arrow.clockwise',
        'swap' => 'arrow.triangle.swap',
        'stop' => 'xmark.octagon',
        'filters' => 'line.3.horizontal.decrease.circle',
        'peek' => 'eye',
        'next' => 'arrow.down',
        'previous' => 'arrow.up',
        'menu' => 'chevron.down',
    ],
];
