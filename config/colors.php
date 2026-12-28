<?php

/*
|--------------------------------------------------------------------------
| Colors
|--------------------------------------------------------------------------
|
| Every color the app draws with, by what it is for, as #RRGGBB or
| #RRGGBBAA. App\Drawing\Palette reads them.
|
| There are two sets with the same names. The colors that stand first are
| for a light window, and those under 'dark', at the end, for a dark one.
| A color that is added goes in both. App\Drawing\ColorSets picks the set
| for what the window is drawn as, and once the app has started
| config('colors') is that set alone.
|
| A toolkit's file, config/toolkits/<toolkit>.php, may give its own color
| for any of these, laid out the same way, which then stands in place of
| the one here.
|
*/

return [
    // Text, and what it stands on.
    'text' => '#000000',
    'window' => '#FFFFFF',
    'stripe' => '#F6F9FD',
    'selection' => '#9CC9FB',
    'selection-unfocused' => '#DCDCDC',
    'message' => '#6B6B6B',

    // A row by its status, as one side has it. 'newer' also stands for a pair that differs with neither
    // side newer: the other side's color tells the two apart.
    'same' => '#000000',
    'newer' => '#FF0000',
    'older' => '#808080',
    'different' => '#FF0000',
    'orphan' => '#6A00D5',
    'unknown' => '#808080',
    'filtered' => '#008080',
    'filtered-background' => '#EBF2F3',

    // The size and time of a folder.
    'folder-extra' => '#969696',

    // The marks of folders, and what is drawn over them and over a file's spot. A folder's own color is a
    // plain one; the statuses beneath it are drawn in theirs.
    'folder' => '#C6DEFA',
    'folder-outline' => '#4A86C9',
    'folder-not-scanned' => '#FFCC00',
    'link-mark' => '#1763D6',
    'error-mark' => '#D70015',
    'expander' => '#6B6B6B',

    // The toolbars: what a button that is on stands on, its edge, and the icons that have a color of their own.
    'bar' => '#F6F6F6',
    'bar-line' => '#D1D1D1',
    'button-on' => '#D1E4FB',
    'button-on-line' => '#8FBAF0',
    'symbol-differences' => '#D70015',
    'symbol-stop' => '#D70015',

    // The gutter, and the result of a content comparison in it.
    'gutter' => '#F1F3F4',
    'gutter-line' => '#D5D8DB',
    'result-same' => '#000000',
    'result-unimportant' => '#0050D8',
    'result-different' => '#FF0000',
    'result-failed' => '#B25000',

    // The figure of two panes in the dialog of Compare Contents.
    'pane' => '#FFFFFF',
    'pane-outline' => '#8A8A8A',

    // The column headers.
    'header' => '#F4F4F4',
    'header-text' => '#3C3C3C',
    'header-line' => '#C9C9C9',

    // A text comparison. What is around its rows and below them, and the numbers of its lines.
    'around' => '#ECECEC',
    'line-number' => '#696969',
    'bracket' => '#8C8C8C',
    'splitter' => '#C9C9C9',

    // A row that differs, on a side that has a line there. A line that only one side has can be told
    // apart with colors of its own, such as #F1E3FF and #FAEEFF.
    'row-important' => '#FFE3E3',
    'row-unimportant' => '#EEEEFF',
    'row-important-orphan' => '#FFE3E3',
    'row-unimportant-orphan' => '#EEEEFF',

    // The lines over a gap: the text color, 70 % of the way to the window's.
    'gap' => '#B3B3B3',

    // What differs inside a line, and the marks for spaces, tabs and line endings.
    'text-important' => '#FF0000',
    'text-unimportant' => '#0000FF',
    'text-whitespace' => '#C3C3C3',

    // The row of the caret, and selected text without the keyboard: 60 % of the way from 'selection' to
    // 'around'.
    'current-row' => '#C0C0C0',
    'selected-text-unfocused' => '#CCDEF2',

    // What editing did to a line, in the gutter and in the thumbnail: not in the file yet, or saved.
    'line-edited' => '#FFE96C',
    'line-saved' => '#A8F59C',

    // The buttons that copy to the other side, the one of the selected rows, and the cross for lines they
    // take out there.
    'copy-button' => '#FFD21F',
    'copy-button-edge' => '#8A6A00',
    'copy-button-selection' => '#3B8CFF',
    'copy-button-selection-edge' => '#0B4FB3',
    'copy-button-removes' => '#D70015',

    // The thumbnail: each row color with the same hue, stronger; the outline of what is on screen; what
    // is laid over the rest; and the mark of the caret's row.
    'thumbnail-important' => '#FF4141',
    'thumbnail-unimportant' => '#4141FF',
    'thumbnail-important-orphan' => '#FF4141',
    'thumbnail-unimportant-orphan' => '#4141FF',
    'thumbnail-outline' => '#808080',
    'thumbnail-unseen' => '#ECECEC33',
    'thumbnail-current' => '#3D9BFF',

    // The pane a dragged folder would be dropped on, laid over its rows.
    'drop' => '#0A84FF30',

    // Home and the settings: the ground, the panel at the side that lists the sessions or the sections with
    // the row that is chosen in it, and the well in the middle of home, where folders are dropped.
    'home' => '#E6ECF5',
    'home-panel' => '#D6E0EE',
    'home-chosen' => '#B5CFF0',
    'home-well' => '#F1F5FB',

    // The same names for a dark window.
    'dark' => [
        // Text, and what it stands on.
        'text' => '#E4E4E4',
        'window' => '#1E1E1E',
        'stripe' => '#24272C',
        'selection' => '#1D4C85',
        'selection-unfocused' => '#464646',
        'message' => '#A0A0A0',

        // A row by its status. The statuses keep the hues they have in the light set.
        'same' => '#E4E4E4',
        'newer' => '#FF7069',
        'older' => '#9C9C9C',
        'different' => '#FF7069',
        'orphan' => '#C792FF',
        'unknown' => '#9C9C9C',
        'filtered' => '#4DB8B8',
        'filtered-background' => '#1F2F31',

        // The size and time of a folder.
        'folder-extra' => '#8F8F8F',

        // The marks of folders, and what is drawn over them.
        'folder' => '#365A84',
        'folder-outline' => '#78AEEA',
        'folder-not-scanned' => '#E0B400',
        'link-mark' => '#5AA9FF',
        'error-mark' => '#FF5F57',
        'expander' => '#A8A8A8',

        // The toolbars.
        'bar' => '#2A2A2A',
        'bar-line' => '#454545',
        'button-on' => '#2A4A70',
        'button-on-line' => '#4878B0',
        'symbol-differences' => '#FF7069',
        'symbol-stop' => '#FF7069',

        // The gutter, and the results in it.
        'gutter' => '#282A2C',
        'gutter-line' => '#3E4144',
        'result-same' => '#E4E4E4',
        'result-unimportant' => '#6FA8FF',
        'result-different' => '#FF7069',
        'result-failed' => '#FFA04D',

        // The figure in the dialog of Compare Contents.
        'pane' => '#2A2A2A',
        'pane-outline' => '#8A8A8A',

        // The column headers.
        'header' => '#2D2D2D',
        'header-text' => '#D0D0D0',
        'header-line' => '#4A4A4A',

        // A text comparison: around its rows, and the rows that differ.
        'around' => '#2A2A2A',
        'line-number' => '#9A9A9A',
        'bracket' => '#8C8C8C',
        'splitter' => '#4A4A4A',
        'row-important' => '#4A2326',
        'row-unimportant' => '#26294F',
        'row-important-orphan' => '#4A2326',
        'row-unimportant-orphan' => '#26294F',

        // The text color, 70 % of the way to the window's.
        'gap' => '#595959',

        // What differs inside a line, and the marks for spaces, tabs and line endings.
        'text-important' => '#FF7B72',
        'text-unimportant' => '#8FA2FF',
        'text-whitespace' => '#6E6E6E',

        // The caret's row, and selected text without the keyboard: 60 % of the way from 'selection' to 'around'.
        'current-row' => '#6A6A6A',
        'selected-text-unfocused' => '#25384E',

        // What editing did to a line.
        'line-edited' => '#C9AE1E',
        'line-saved' => '#3F9A3A',

        // The buttons that copy to the other side.
        'copy-button' => '#FFD21F',
        'copy-button-edge' => '#8A6A00',
        'copy-button-selection' => '#4C9BFF',
        'copy-button-selection-edge' => '#1B5FBF',
        'copy-button-removes' => '#FF5F57',

        // The thumbnail.
        'thumbnail-important' => '#E5534B',
        'thumbnail-unimportant' => '#6C7CFF',
        'thumbnail-important-orphan' => '#E5534B',
        'thumbnail-unimportant-orphan' => '#6C7CFF',
        'thumbnail-outline' => '#A0A0A0',
        'thumbnail-unseen' => '#2A2A2A55',
        'thumbnail-current' => '#3D9BFF',

        // The pane a dragged folder would be dropped on.
        'drop' => '#0A84FF40',

        // Home.
        'home' => '#22262D',
        'home-panel' => '#1A1E25',
        'home-chosen' => '#5AA9FF38',
        'home-well' => '#2A313C',
    ],
];
