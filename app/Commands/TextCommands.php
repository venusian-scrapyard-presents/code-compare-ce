<?php

namespace App\Commands;

use App\Sessions\TextFilter;
use App\Text\Side;
use App\Workspace\TabKind;
use App\Workspace\TextBrowser;
use App\Workspace\TextComparison;
use App\Workspace\Workspace;
use Closure;

/**
 * The commands on a text comparison that change neither text.
 */
class TextCommands
{
    /**
     * @return list<Command>
     */
    public static function all(): array
    {
        return [
            ...self::selecting(),
            ...self::showing(),
            ...self::going(),
            ...self::inMenus(),
        ];
    }

    /**
     * The ids in the menu of the text and of the gutter, in their order. A line is drawn between the lists.
     *
     * @return list<list<string>>
     */
    public static function contextMenu(): array
    {
        return [
            ['text.copy-to-other', 'text.copy-line-to-other'],
            ['text.cut', 'text.copy', 'text.paste', 'text.delete'],
            ['text.select-section', 'text.select-all'],
        ];
    }

    /**
     * The ids in the menu of the thumbnail.
     *
     * @return list<list<string>>
     */
    public static function thumbnailMenu(): array
    {
        return [['text.thumbnail-scrolling', 'text.hide-thumbnail']];
    }

    /**
     * The ids in the menu of a bar that stands for hidden rows.
     *
     * @param  bool  $isOpen  Whether its rows are shown all the same.
     * @return list<list<string>>
     */
    public static function barMenu(bool $isOpen): array
    {
        return [[$isOpen ? 'text.collapse-gap' : 'text.expand-gap'], ['text.hidden-counts']];
    }

    /**
     * @return list<Command>
     */
    private static function selecting(): array
    {
        $hasRows = fn (TextComparison $text) => $text->rows->count() > 0;

        return [
            self::command('text.select-all', 'Select All Lines', null, self::browsing(fn (TextBrowser $browser) => $browser->selectAll()), $hasRows, shortcut: 'Primary+A', replaces: 'standard.select-all'),
            self::command(
                'text.select-section',
                'Select Section',
                Group::EDIT,
                self::browsing(fn (TextBrowser $browser) => $browser->selectSection()),
                fn (TextComparison $text) => ! is_null($text->differences->sectionAt($text->selection->row)),
                shortcut: 'Primary+D',
            ),
            new Command(
                id: 'text.full-edit',
                title: 'Full Edit',
                group: Group::EDIT,
                run: self::browsing(fn (TextBrowser $browser) => $browser->switchFullEdit()),
                shortcut: 'Alt+Enter',
                tab: TabKind::TEXT,
                checked: self::displays('fullEdit'),
                beginsSection: true,
            ),
        ];
    }

    /**
     * @return list<Command>
     */
    private static function showing(): array
    {
        $filter = fn (string $id, string $title, TextFilter $filter, string $shortcut) => new Command(
            id: $id,
            title: $title,
            group: Group::VIEW,
            run: fn (Workspace $workspace) => self::filter($workspace, $filter),
            shortcut: $shortcut,
            tab: TabKind::TEXT,
            checked: fn (Workspace $workspace) => $workspace->text()->session->settings->filter === $filter,
        );

        return [
            $filter('text.show-all', 'Show All', TextFilter::ALL, 'Primary+1'),
            $filter('text.show-differences', 'Show Differences', TextFilter::DIFFERENCES, 'Primary+2'),
            $filter('text.show-same', 'Show Same', TextFilter::SAME, 'Primary+3'),
            self::display('text.show-context', 'Show Context', 'context'),
            new Command(
                id: 'text.ignore-unimportant',
                title: 'Ignore Unimportant Differences',
                group: Group::VIEW,
                run: self::ignoreUnimportant(...),
                tab: TabKind::TEXT,
                checked: fn (Workspace $workspace) => $workspace->text()->session->settings->comparison->ignoreUnimportant,
                beginsSection: true,
            ),
            self::display('text.whitespace', 'Visible Whitespace', 'whitespace', beginsSection: true),
            self::display('text.line-numbers', 'Line Numbers', 'lineNumbers'),
            self::display('text.thumbnail', 'Thumbnail', 'thumbnail'),
            self::display('text.details', 'Line Details', 'details'),
        ];
    }

    /**
     * @return list<Command>
     */
    private static function going(): array
    {
        $hasRows = fn (TextComparison $text) => $text->rows->count() > 0;
        $go = fn (string $id, string $title, string $shortcut, Closure $act, Closure $enabled, bool $first = false) => self::command(
            $id, $title, Group::ACTIONS, self::browsing($act), $enabled, $shortcut, $first,
        );
        $isOn = fn (Side $side) => fn (TextComparison $text) => $text->selection->side === $side;
        $goOver = fn (TextBrowser $browser, TextComparison $text) => $browser->goTo($text->selection->side->other());

        return [
            $go('text.next-section', 'Next Difference Section', 'Alt+Down', fn (TextBrowser $browser) => $browser->goToSection(1), $hasRows),
            $go('text.previous-section', 'Previous Difference Section', 'Alt+Up', fn (TextBrowser $browser) => $browser->goToSection(-1), $hasRows),
            $go('text.next-difference', 'Next Difference', 'Ctrl+Alt+Down', fn (TextBrowser $browser) => $browser->goToDifference(1), $hasRows),
            $go('text.previous-difference', 'Previous Difference', 'Ctrl+Alt+Up', fn (TextBrowser $browser) => $browser->goToDifference(-1), $hasRows),
            $go('text.go-left', 'Go Left', 'Ctrl+Shift+Left', fn (TextBrowser $browser) => $browser->goTo(Side::LEFT), $isOn(Side::RIGHT), first: true),
            $go('text.go-right', 'Go Right', 'Ctrl+Shift+Right', fn (TextBrowser $browser) => $browser->goTo(Side::RIGHT), $isOn(Side::LEFT)),
            $go('text.go-next', 'Go Next', 'F6', $goOver, fn () => true),
            $go('text.go-previous', 'Go Prev', 'Shift+F6', $goOver, fn () => true),
        ];
    }

    /**
     * Commands that are only in the menu of what they act on.
     *
     * @return list<Command>
     */
    private static function inMenus(): array
    {
        $bar = fn (string $id, string $title, bool $isOpen) => self::command(
            $id,
            $title,
            null,
            self::touching(fn (TextComparison $text) => $text->toggleBar($text->bar)),
            fn (TextComparison $text) => ! is_null($text->bar) && $text->rows->barOf($text->bar)?->isOpen === $isOpen,
        );

        return [
            self::display('text.thumbnail-scrolling', 'Allow Scrolling', 'thumbnailScrolls', group: null),
            new Command(
                id: 'text.hide-thumbnail',
                title: 'Hide Thumbnail',
                group: null,
                run: self::touching(fn (TextComparison $text) => $text->show($text->display->with(thumbnail: false))),
                tab: TabKind::TEXT,
                enabled: fn (Workspace $workspace) => $workspace->text()->display->thumbnail,
            ),
            $bar('text.expand-gap', 'Expand Filtered Gap', false),
            $bar('text.collapse-gap', 'Collapse Filtered Gap', true),
            self::display('text.hidden-counts', 'Show Filtered Line Counts', 'hiddenCounts', group: null),
        ];
    }

    /**
     * A command that needs the files to have been read.
     *
     * @param  Closure(Workspace): mixed  $run
     * @param  Closure(TextComparison): bool  $enabled
     */
    private static function command(
        string $id,
        string $title,
        ?Group $group,
        Closure $run,
        Closure $enabled,
        ?string $shortcut = null,
        bool $beginsSection = false,
        ?string $replaces = null,
    ): Command {
        return new Command(
            id: $id,
            title: $title,
            group: $group,
            run: $run,
            shortcut: $shortcut,
            tab: TabKind::TEXT,
            enabled: fn (Workspace $workspace) => ! is_null($workspace->text()->editing) && $enabled($workspace->text()),
            beginsSection: $beginsSection,
            replaces: $replaces,
        );
    }

    /**
     * A command that turns one part of how the tab is shown on or off.
     *
     * @param  string  $part  A property of TextDisplay.
     */
    private static function display(string $id, string $title, string $part, ?Group $group = Group::VIEW, bool $beginsSection = false): Command
    {
        return new Command(
            id: $id,
            title: $title,
            group: $group,
            run: self::touching(fn (TextComparison $text) => $text->show($text->display->with(...[$part => ! $text->display->{$part}]))),
            tab: TabKind::TEXT,
            checked: self::displays($part),
            beginsSection: $beginsSection,
        );
    }

    /**
     * @return Closure(Workspace): bool
     */
    private static function displays(string $part): Closure
    {
        return fn (Workspace $workspace) => $workspace->text()->display->{$part};
    }

    /**
     * Act on the comparison in the active tab, and say that it changed.
     *
     * @param  Closure(TextComparison): mixed  $act
     * @return Closure(Workspace): void
     */
    private static function touching(Closure $act): Closure
    {
        return function (Workspace $workspace) use ($act): void {
            $workspace->text()->notify(null);
            $act($workspace->text());
            $workspace->touch($workspace->active);
        };
    }

    /**
     * Do what the keyboard and the pointer can do too, and say that the comparison changed.
     *
     * @param  Closure(TextBrowser, TextComparison): mixed  $act
     * @return Closure(Workspace): void
     */
    private static function browsing(Closure $act): Closure
    {
        return function (Workspace $workspace) use ($act): void {
            $act(new TextBrowser($workspace, $workspace->active), $workspace->text());
            $workspace->touch($workspace->active);
        };
    }

    private static function filter(Workspace $workspace, TextFilter $filter): void
    {
        $text = $workspace->text();
        $text->notify(null);
        $workspace->changeSession($workspace->active, $text->session->with($text->session->settings->with(filter: $filter)));
    }

    private static function ignoreUnimportant(Workspace $workspace): void
    {
        $text = $workspace->text();
        $settings = $text->session->settings;
        $comparison = $settings->comparison->with(ignoreUnimportant: ! $settings->comparison->ignoreUnimportant);

        $text->notify(null);
        $workspace->changeSession($workspace->active, $text->session->with($settings->with(comparison: $comparison)));
    }
}
