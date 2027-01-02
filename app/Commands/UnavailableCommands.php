<?php

namespace App\Commands;

use App\Workspace\Question;
use App\Workspace\Questions;
use App\Workspace\TabKind;

/**
 * What the toolbars offer and the app does not do. A button says so when it is pressed. One that comes to do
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
            ], isChoice: true),
            ...$this->tell(TabKind::TEXT, [
                'text.sessions' => 'Sessions',
                'text.format' => 'Format',
            ]),
        ];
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
