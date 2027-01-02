<?php

namespace App\Commands;

use App\Workspace\TabKind;

/**
 * The toolbar of each kind of tab, made of the registered commands as the menus are. It is that of the active
 * tab, since the commands are.
 */
class Toolbar
{
    public function __construct(private readonly Registry $commands) {}

    /**
     * The buttons from the left, in sections with a line between them.
     *
     * @return list<list<BarButton>>
     */
    public function sections(TabKind $kind): array
    {
        return match ($kind) {
            TabKind::HOME => [],
            TabKind::FOLDERS => $this->forFolders(),
            TabKind::TEXT => $this->forText(),
        };
    }

    /**
     * The buttons at the right end.
     *
     * @return list<BarButton>
     */
    public function trailing(TabKind $kind): array
    {
        return $kind !== TabKind::FOLDERS ? [] : [
            $this->button('folders.filters', 'Filters', 'filters', 'Edit which files and folders are compared'),
            $this->button('folders.peek', 'Peek', 'peek', 'Show for a moment what the filters hide'),
        ];
    }

    /**
     * @return list<list<BarButton>>
     */
    private function forFolders(): array
    {
        return [
            [
                $this->button('tabs.home', 'Home', 'home', 'Go back to the start page in this tab'),
                $this->button('folders.sessions', 'Sessions', 'sessions', 'Open a remembered session', hasArrow: true),
            ],
            [
                $this->button('folders.show-all', 'All', 'all', 'Show every file'),
                $this->button('folders.show-differences', 'Diffs', 'differences', 'Show what differs or is on one side only', [
                    ['folders.show-differences', 'folders.show-differences-no-orphans', 'folders.show-no-orphans', 'folders.show-orphans'],
                    ['folders.show-left-newer', 'folders.show-left-newer-orphans', 'folders.show-left-orphans'],
                    ['folders.show-right-newer', 'folders.show-right-newer-orphans', 'folders.show-right-orphans'],
                ], hasArrow: true),
                $this->button('folders.show-same', 'Same', 'same', 'Show what is the same on both sides'),
            ],
            [$this->structure()],
            [
                $this->button('folders.ignore-unimportant', 'Minor', 'minor', 'Take unimportant differences as the same'),
                $this->button('folders.rules', 'Rules', 'rules', 'Change how files are compared'),
                $this->copy(),
                $this->button('folders.expand-all', 'Expand', 'expand', 'Open every folder'),
                $this->button('folders.collapse-all', 'Collapse', 'collapse', 'Close every folder'),
                $this->button('folders.select-all', 'Select', 'select', 'Select every row'),
                $this->button('folders.select-all-files', 'Files', 'files', 'Select every file'),
                $this->button('folders.refresh', 'Refresh', 'refresh', 'Read the open folders again'),
                $this->button('folders.swap-sides', 'Swap', 'swap', 'Exchange the left and the right folder'),
                $this->button('folders.stop', 'Stop', 'stop', 'Stop what is running'),
            ],
        ];
    }

    /**
     * @return list<list<BarButton>>
     */
    private function forText(): array
    {
        return [
            [
                $this->button('tabs.home', 'Home', 'home', 'Go back to the start page in this tab'),
                $this->button('text.sessions', 'Sessions', 'sessions', 'Open a remembered session', hasArrow: true),
            ],
            [
                $this->button('text.show-all', 'All', 'all', 'Show every line'),
                $this->button('text.show-differences', 'Diffs', 'differences', 'Show the lines that differ'),
                $this->button('text.show-same', 'Same', 'same', 'Show the lines that are the same'),
                $this->button('text.show-context', 'Context', 'context', 'Show the lines around a difference too'),
                $this->button('text.ignore-unimportant', 'Minor', 'minor', 'Take unimportant differences as the same'),
            ],
            [
                $this->button('text.rules', 'Rules', 'rules', 'Change how the texts are compared'),
                $this->button('text.format', 'Format', 'format', 'Choose the format of the files', hasArrow: true),
                $this->button('text.copy-to-other', 'Copy', 'copy', 'Copy the selected lines, or the difference at the caret, to the other side'),
                $this->button('text.full-edit', 'Edit', 'edit', 'Type in the texts'),
            ],
            [
                $this->button('text.next-section', 'Next Section', 'next', 'Go to the next difference'),
                $this->button('text.previous-section', 'Prev Section', 'previous', 'Go to the difference before'),
                $this->button('text.swap', 'Swap', 'swap', 'Exchange the left and the right file'),
                $this->button('text.reload', 'Reload', 'refresh', 'Read both files again'),
            ],
        ];
    }

    /**
     * The ways to show folders. It has the name of the one that is on.
     */
    private function structure(): BarButton
    {
        $ways = [
            'folders.always-show-folders' => ['All', 'structure-always'],
            'folders.compare-structure' => ['Structure', 'structure'],
            'folders.only-files' => ['Files', 'structure-files'],
            'folders.ignore-structure' => ['Flatten', 'structure-ignored'],
        ];
        $on = array_find(array_keys($ways), $this->commands->isChecked(...)) ?? 'folders.compare-structure';
        [$label, $symbol] = $ways[$on];

        return $this->menu('structure', $on, $label, $symbol, 'Choose when folders are shown', array_keys($ways), $this->commands->isChecked($on), hasArrow: true);
    }

    /**
     * Copy to the side the selection can go to, or a choice of the two.
     */
    private function copy(): BarButton
    {
        $ways = array_values(array_filter(['folders.copy-left', 'folders.copy-right'], $this->commands->isEnabled(...)));

        return match (count($ways)) {
            2 => $this->menu('copy', $ways[0], 'Copy', 'copy', 'Copy what is selected to one side or the other', $ways),
            1 => $this->button($ways[0], 'Copy', substr($ways[0], strlen('folders.')), 'Copy what is selected to the other side', key: 'copy'),
            default => $this->button('folders.copy-right', 'Copy', 'copy', 'Copy what is selected to the other side', key: 'copy'),
        };
    }

    /**
     * @param  list<list<string>>  $menu
     */
    private function button(
        string $id,
        string $label,
        string $symbol,
        string $hint,
        array $menu = [],
        bool $hasArrow = false,
        ?string $key = null,
    ): BarButton {
        return new BarButton(
            $key ?? substr($id, strpos($id, '.') + 1),
            $id,
            $label,
            $symbol,
            $hint,
            $this->commands->isEnabled($id),
            array_any([$id, ...array_merge(...$menu)], $this->commands->isChecked(...)),
            $menu,
            $hasArrow,
        );
    }

    /**
     * A button that only opens a menu.
     *
     * @param  list<string>  $ids
     */
    private function menu(
        string $key,
        string $id,
        string $label,
        string $symbol,
        string $hint,
        array $ids,
        bool $isPressed = false,
        bool $hasArrow = false,
    ): BarButton {
        $isEnabled = array_any($ids, fn (string $id) => $this->commands->isEnabled($id));

        return new BarButton($key, $id, $label, $symbol, $hint, $isEnabled, $isPressed, [$ids], $hasArrow, opensMenu: true);
    }
}
