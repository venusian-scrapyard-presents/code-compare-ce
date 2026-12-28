<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Folder
    |--------------------------------------------------------------------------
    |
    | Where a file is kept as it was before a save replaced it, when the user
    | has asked for backups in the settings. Each file has a folder of its own
    | in it. Only the user can read what is in it.
    |
    */

    'folder' => storage_path('app/private/backups'),

    /*
    |--------------------------------------------------------------------------
    | Keep
    |--------------------------------------------------------------------------
    |
    | How many backups of one file stay. When a save has written one more, the
    | oldest are deleted. It is 1 at the least.
    |
    */

    'keep' => 5,
];
