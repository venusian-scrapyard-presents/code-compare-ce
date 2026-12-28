<?php

/*
|--------------------------------------------------------------------------
| Shortcuts off a Mac
|--------------------------------------------------------------------------
|
| A command's shortcut stands with the command and is a Mac's. Where Command
| and Control are one key, some of those are another command's, move the
| caret, or are the desktop's own. The commands here have these instead, by
| their ids. Every other command keeps its own, with Control for Primary.
|
*/

return [
    // Control and Alt with an arrow go to another workspace.
    'text.copy-to-right' => 'Alt+Right',
    'text.copy-to-left' => 'Alt+Left',
    'text.next-difference' => 'F8',
    'text.previous-difference' => 'Shift+F8',
    'folders.next-difference' => 'F8',
    'folders.previous-difference' => 'Shift+F8',

    // Control with an arrow moves the caret by a word, and with Shift selects it.
    'text.copy-line-to-right' => 'Alt+Shift+Right',
    'text.copy-line-to-left' => 'Alt+Shift+Left',
    'text.go-left' => 'Alt+1',
    'text.go-right' => 'Alt+2',

    // Control, not Alt, is held to delete by a word.
    'text.delete-to-word-start' => 'Primary+Backspace',
    'text.delete-to-word-end' => 'Primary+Delete',
    'text.delete-to-line-start' => 'Primary+Shift+Backspace',

    // Control, Shift and Home select to the start of a text.
    'tabs.home' => 'Alt+Home',

    // What these are on other desktops.
    'tabs.previous' => 'Primary+PageUp',
    'tabs.next' => 'Primary+PageDown',
    'folders.delete' => 'Delete',
    'folders.refresh' => 'F5',
];
