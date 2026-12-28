<?php

namespace App\Commands;

use App\Workspace\Question;
use App\Workspace\Questions;
use App\Workspace\TabKind;

/**
 * What the toolbars and the menu of a row offer and the app does not do. A button says so when it is
 * pressed. An item of a row's menu is there to keep its place, and cannot be chosen. One that comes to do
 * something moves to the commands of its kind, under the same id.
 */
class UnavailableCommands
{
    public function __construct(private readonly Questions $questions) {}

    /**
     * @return list<Command>
     */
    public function all(): array
    {
        return [
            ...$this->tell(TabKind::FOLDERS, [
                'folders.sessions' => 'Sessions',
                'folders.rules' => 'Rules',
                'folders.filters' => 'Filters',
                'folders.peek' => 'Peek',
            ]),
            ...$this->tell(TabKind::FOLDERS, [
                'folders.ignore-structure' => 'Ignore Folder Structure',
                'folders.show-differences-no-orphans' => 'Show Differences but No Orphans',
                'folders.show-no-orphans' => 'Show No Orphans',
                'folders.show-orphans' => 'Show Orphans',
                'folders.show-left-newer' => 'Show Left Newer',
                'folders.show-left-newer-orphans' => 'Show Left Newer and Left Orphans',
                'folders.show-left-orphans' => 'Show Left Orphans',
                'folders.show-right-newer' => 'Show Right Newer',
                'folders.show-right-newer-orphans' => 'Show Right Newer and Right Orphans',
                'folders.show-right-orphans' => 'Show Right Orphans',
            ], isChoice: true),
            ...$this->keepPlace(TabKind::FOLDERS, [
                'folders.open-with' => 'Open With',
                'folders.compare-to' => 'Compare To…',
                'folders.copy-to-folder' => 'Copy to Folder…',
                'folders.move-to-folder' => 'Move to Folder…',
                'folders.rename' => 'Rename',
                'folders.attributes' => 'Attributes…',
                'folders.touch' => 'Touch…',
                'folders.exclude' => 'Exclude…',
                'folders.new-folder' => 'New Folder…',
                'folders.copy-filename' => 'Copy Filename',
                'folders.ignored' => 'Ignored',
                'folders.file-compare-report' => 'File Compare Report…',
                'folders.synchronize' => 'Synchronize',
            ]),
            ...$this->tell(TabKind::TEXT, [
                'text.sessions' => 'Sessions',
                'text.rules' => 'Rules',
                'text.format' => 'Format',
                'text.swap' => 'Swap',
            ]),
        ];
    }

    /**
     * @param  array<string, string>  $names  What each is called, by its id.
     * @return list<Command>
     */
    private function keepPlace(TabKind $tab, array $names): array
    {
        return array_map(fn (string $id, string $name) => new Command(
            id: $id,
            title: $name,
            group: null,
            run: fn () => null,
            tab: $tab,
            enabled: fn () => false,
        ), array_keys($names), $names);
    }

    /**
     * @param  array<string, string>  $names  What each is called, by its id.
     * @param  bool  $isChoice  Whether they are among choices of which one is checked.
     * @return list<Command>
     */
    private function tell(TabKind $tab, array $names, bool $isChoice = false): array
    {
        return array_map(fn (string $id, string $name) => new Command(
            id: $id,
            title: $name,
            group: null,
            run: fn () => $this->questions->ask(new Question("{$name} is not available yet.", '', ['OK']), fn () => null),
            tab: $tab,
            checked: $isChoice ? fn () => false : null,
        ), array_keys($names), $names);
    }
}
