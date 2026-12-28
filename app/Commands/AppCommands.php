<?php

namespace App\Commands;

use App\Workspace\Leaving;
use App\Workspace\Workspace;
use Closure;

/**
 * The commands on the app itself.
 */
class AppCommands
{
    /**
     * @param  Leaving  $leaving  Asks before anything in a tab would be lost.
     * @param  Closure(): void  $quit  Ends the app.
     * @return list<Command>
     */
    public static function all(Leaving $leaving, Closure $quit): array
    {
        return [
            new Command(
                id: 'app.quit',
                title: 'Quit',
                group: null,
                run: fn (Workspace $workspace) => $leaving->settle($workspace->tabs, $quit),
                shortcut: 'Primary+Q',
                replaces: 'standard.quit',
            ),
        ];
    }
}
