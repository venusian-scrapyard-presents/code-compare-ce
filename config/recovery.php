<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Folder
    |--------------------------------------------------------------------------
    |
    | Where unsaved text is written down while it is being edited, so that it
    | can be offered again after the app ended without having asked about it.
    | Only the user can read what is in it.
    |
    */

    'folder' => storage_path('app/private/recovery'),

    /*
    |--------------------------------------------------------------------------
    | Interval
    |--------------------------------------------------------------------------
    |
    | The shortest time between two writes for one comparison, in seconds. It
    | is also the most typing that a crash can lose.
    |
    */

    'every' => 30.0,
];
