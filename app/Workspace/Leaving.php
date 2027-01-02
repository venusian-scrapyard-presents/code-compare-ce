<?php

namespace App\Workspace;

use App\Folders\Transfers\Action;
use Closure;

/**
 * Asks everything there is to ask before tabs go: closing one, going home, and quitting.
 *
 * A run that is under way, comparing contents or copying, comes first, because a Cancel there must find every
 * text as it was. Unsaved text comes after it. A run ends when its tab goes; when the app ends, it is stopped
 * here, and the files that are being changed are finished first.
 */
class Leaving
{
    public function __construct(
        private readonly Workspace $workspace,
        private readonly Questions $questions,
        private readonly UnsavedText $unsaved,
        private readonly FilesInHand $files = new FilesInHand,
    ) {}

    /**
     * Go on at once when nothing would be lost with the tabs, and otherwise when the user agrees.
     *
     * @param  list<Tab>  $tabs
     * @param  Closure(): void  $then
     */
    public function settle(array $tabs, Closure $then): void
    {
        if (! $this->questions->isAsking()) {
            $this->ask(array_values(array_filter($tabs, $this->isRunning(...))), $tabs, $this->workspace->active, $then);
        }
    }

    /**
     * End the app: go on once the user agrees and no file is being changed any more.
     *
     * @param  Closure(): void  $then
     */
    public function quit(Closure $then): void
    {
        $this->settle($this->workspace->tabs, fn () => $this->files->finish($then));
    }

    /**
     * Whether the app cannot end at once.
     */
    public function holdsTheApp(): bool
    {
        return $this->hasToAsk($this->workspace->tabs) || $this->files->areThere();
    }

    /**
     * Whether something would be asked.
     *
     * @param  list<Tab>  $tabs
     */
    public function hasToAsk(array $tabs): bool
    {
        return array_any($tabs, fn (Tab $tab) => $tab->isChanged() || $this->isRunning($tab));
    }

    /**
     * @param  list<Tab>  $running  The tabs with a run that has not been asked about.
     * @param  list<Tab>  $tabs
     * @param  Tab  $before  The tab to go back to after a Cancel.
     * @param  Closure(): void  $then
     */
    private function ask(array $running, array $tabs, Tab $before, Closure $then): void
    {
        $this->workspace->activate($running[0] ?? $before);

        if ($running === []) {
            $this->unsaved->settle($tabs, $then);

            return;
        }

        $tab = array_shift($running);

        $this->questions->ask($this->question($tab), fn (int $answer) => $answer === 0
            ? $this->ask($running, $tabs, $before, $then)
            : $this->workspace->activate($before));
    }

    private function question(Tab $tab): Question
    {
        $transfer = array_find($tab->content->runs, fn (ShownRun $shown) => $shown instanceof TransferRun && ! $shown->isOver());
        $left = array_sum(array_map(fn (ShownRun $shown) => $shown->isOver() ? 0 : $shown->progress()->remaining(), $tab->content->runs));

        $change = array_find($tab->content->runs, fn (ShownRun $shown) => ! $shown instanceof ContentRun && ! $shown->isOver());

        if (is_null($transfer) && ! is_null($change)) {
            return new Question(
                "Stop “{$change->name()}”?",
                "“{$tab->title()}” is still at it, ".$this->left($left, 'item').'. What was done so far stays done, and what is being done now is finished first.',
                ['Stop', 'Cancel'],
            );
        }

        if (is_null($transfer)) {
            return new Question(
                'Stop comparing contents?',
                "“{$tab->title()}” is still comparing files, ".$this->left($left, 'pair').'. What was found so far goes with the tab.',
                ['Stop', 'Cancel'],
            );
        }

        [$doing, $past] = $transfer->action() === Action::COPY ? ['copying', 'copied'] : ['moving', 'moved'];

        return new Question(
            "Stop {$doing}?",
            "“{$tab->title()}” is still {$doing} files, ".$this->left($left, 'item').". What was {$past} so far stays {$past}, and the files that are being {$past} now are finished first.",
            ['Stop', 'Cancel'],
        );
    }

    /**
     * How much there is still to do. While folders are being read the number of pairs is not known.
     */
    private function left(int $count, string $thing): string
    {
        return match ($count) {
            0 => 'and has not counted them yet',
            1 => "with 1 {$thing} to go",
            default => 'with '.number_format($count)." {$thing}s to go",
        };
    }

    private function isRunning(Tab $tab): bool
    {
        return $tab->content instanceof FolderComparison && $tab->content->isRunning();
    }
}
