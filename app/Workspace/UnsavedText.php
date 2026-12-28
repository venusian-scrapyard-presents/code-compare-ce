<?php

namespace App\Workspace;

use App\Text\Side;
use Closure;

/**
 * Asks what is to become of unsaved text before something would drop it: closing a tab, going home,
 * quitting, reading the files again or comparing others.
 *
 * It asks for one side after another, and does nothing until all are answered. Then it saves the sides to
 * be saved, and goes on once they are. After a Cancel, there or on the way, nothing is dropped.
 */
class UnsavedText
{
    /** @var list<Closure(Tab, Side): mixed> */
    private array $discardListeners = [];

    public function __construct(
        private readonly Workspace $workspace,
        private readonly Questions $questions,
        private readonly TextSaver $saver,
    ) {}

    /**
     * Hear of each side whose text the user discards, once everything is answered and saved, and right
     * before the text goes.
     *
     * @param  Closure(Tab, Side): mixed  $listener
     */
    public function onDiscard(Closure $listener): void
    {
        $this->discardListeners[] = $listener;
    }

    /**
     * Go on at once when none of the tabs has unsaved text, and otherwise when the user agrees.
     *
     * @param  list<Tab>  $tabs
     * @param  Closure(): void  $then
     */
    public function settle(array $tabs, Closure $then): void
    {
        if ($this->questions->isAsking()) {
            return;
        }

        $unsaved = [];

        foreach ($tabs as $tab) {
            foreach ($tab->content instanceof TextComparison ? $tab->content->editing?->unsavedSides() ?? [] : [] as $side) {
                $unsaved[] = [$tab, $side];
            }
        }

        $this->ask($unsaved, [], $this->workspace->active, function () use ($unsaved, $then): void {
            // What was to be saved is saved by now, so what is still unsaved was discarded.
            foreach ($unsaved as [$tab, $side]) {
                if ($tab->content->editing->isModified($side)) {
                    array_map(fn (Closure $listener) => $listener($tab, $side), $this->discardListeners);
                }
            }

            $then();
        });
    }

    /**
     * @param  list<array{Tab, Side}>  $unsaved  What has not been asked about.
     * @param  list<array{Tab, Side}>  $toSave
     * @param  Tab  $before  The tab to go back to after a Cancel.
     * @param  Closure(): void  $then
     */
    private function ask(array $unsaved, array $toSave, Tab $before, Closure $then): void
    {
        if ($unsaved === []) {
            $this->save($toSave, $then);

            return;
        }

        [$tab, $side] = $next = array_shift($unsaved);
        $path = $tab->content->path($side);
        $where = $side === Side::LEFT ? 'left' : 'right';
        $name = $path === '' ? "the {$where} side" : '“'.basename($path).'”';
        $question = new Question(
            "Save changes to {$name}?",
            ($path === '' ? 'It has no file yet.' : "It is the {$where} file, in ".dirname($path).'.')."\nDiscard loses what was changed since it was last saved.",
            ['Save', 'Cancel', 'Discard'],
            loses: 'Discard',
        );

        $this->workspace->activate($tab);
        $this->questions->ask($question, fn (int $answer) => match ($answer) {
            0 => $this->ask($unsaved, [...$toSave, $next], $before, $then),
            2 => $this->ask($unsaved, $toSave, $before, $then),
            default => $this->workspace->activate($before),
        });
    }

    /**
     * @param  list<array{Tab, Side}>  $toSave
     * @param  Closure(): void  $then
     */
    private function save(array $toSave, Closure $then): void
    {
        if ($toSave === []) {
            $then();

            return;
        }

        [$tab, $side] = array_shift($toSave);
        $this->saver->save($tab, $side, function (bool $isSaved) use ($toSave, $then): void {
            if ($isSaved) {
                $this->save($toSave, $then);
            }
        });
    }
}
