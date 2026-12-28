<?php

namespace App\Commands;

use App\Workspace\Leaving;
use App\Workspace\Tab;
use App\Workspace\TabKind;
use App\Workspace\Workspace;

/**
 * The commands on tabs, which work whatever a tab shows.
 */
class TabCommands
{
    /**
     * @param  Leaving  $leaving  Asks before a tab goes with which something would be lost.
     * @return list<Command>
     */
    public static function all(Leaving $leaving): array
    {
        $hasOthers = fn (Workspace $workspace) => count($workspace->tabs) > 1;

        return [
            new Command(
                id: 'tabs.new',
                title: 'New Tab',
                group: Group::FILE,
                run: fn (Workspace $workspace) => $workspace->newTab(),
                shortcut: 'Primary+T',
            ),
            new Command(
                id: 'tabs.close',
                title: 'Close Tab',
                group: Group::FILE,
                run: fn (Workspace $workspace, Tab $tab) => $leaving->settle([$tab], fn () => $workspace->close($tab)),
                shortcut: 'Primary+W',
                enabled: fn (Workspace $workspace, Tab $tab) => $hasOthers($workspace) || $tab->kind() !== TabKind::HOME,
                onAnyTab: true,
            ),
            new Command(
                id: 'tabs.home',
                title: 'Home',
                group: Group::FILE,
                run: fn (Workspace $workspace, Tab $tab) => $leaving->settle([$tab], fn () => $workspace->home()),
                shortcut: 'Primary+Shift+Home',
                enabled: fn (Workspace $workspace) => $workspace->active->kind() !== TabKind::HOME,
            ),
            new Command(
                id: 'tabs.next',
                title: 'Next Tab',
                group: Group::WINDOW,
                run: fn (Workspace $workspace) => $workspace->next(),
                shortcut: 'Primary+Shift+]',
                enabled: $hasOthers,
            ),
            new Command(
                id: 'tabs.previous',
                title: 'Previous Tab',
                group: Group::WINDOW,
                run: fn (Workspace $workspace) => $workspace->previous(),
                shortcut: 'Primary+Shift+[',
                enabled: $hasOthers,
            ),
        ];
    }
}
