<?php

namespace App\Commands;

use Closure;

/**
 * The command that shows the app's settings.
 */
class SettingsCommands
{
    /**
     * @param  Closure(): void  $open  Shows the window of the settings.
     * @return list<Command>
     */
    public static function all(Closure $open): array
    {
        return [
            new Command(
                id: 'app.settings',
                title: 'Settings…',
                group: null,
                run: fn () => $open(),
                shortcut: 'Primary+,',
                replaces: 'standard.preferences',
            ),
        ];
    }
}
