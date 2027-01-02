<?php

namespace App\Commands;

use App\Workspace\HomeBrowser;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Closure;

/**
 * The commands on home. The session they act on is the one home tells about.
 */
class HomeCommands
{
    /**
     * @return list<Command>
     */
    public static function all(): array
    {
        // While home asks about a folder, its path is being typed: the arrows and the key that deletes are the field's.
        $hasSession = fn (Workspace $workspace) => is_null($workspace->homePage()->missing)
            && ! is_null(self::home($workspace)->shown());

        return [
            self::command('home.folder-compare', 'Folder Compare', fn (HomeBrowser $home) => $home->openEmpty(), beginsSection: true),
            self::command('home.text-compare', 'Text Compare', fn (HomeBrowser $home) => $home->openEmptyText()),
            self::command('home.open-session', 'Open Session', fn (HomeBrowser $home) => $home->openShown(), $hasSession),
            self::command('home.next-session', 'Next Session', fn (HomeBrowser $home) => $home->chooseNext(), $hasSession, shortcut: 'Down'),
            self::command('home.previous-session', 'Previous Session', fn (HomeBrowser $home) => $home->choosePrevious(), $hasSession, shortcut: 'Up'),
            self::command('home.forget-session', 'Remove Session from List', fn (HomeBrowser $home) => $home->forgetShown(), $hasSession, shortcut: 'Backspace'),
        ];
    }

    /**
     * @param  Closure(HomeBrowser): mixed  $run
     * @param  (Closure(Workspace): bool)|null  $enabled
     */
    private static function command(
        string $id,
        string $title,
        Closure $run,
        ?Closure $enabled = null,
        ?string $shortcut = null,
        bool $beginsSection = false,
    ): Command {
        return new Command(
            id: $id,
            title: $title,
            group: Group::FILE,
            run: fn (Workspace $workspace) => $run(self::home($workspace)),
            shortcut: $shortcut,
            tab: TabKind::HOME,
            enabled: $enabled,
            beginsSection: $beginsSection,
        );
    }

    private static function home(Workspace $workspace): HomeBrowser
    {
        return new HomeBrowser($workspace, $workspace->active);
    }
}
