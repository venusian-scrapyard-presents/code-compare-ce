<?php

namespace App\Workspace;

use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Place;
use App\Folders\Transfers\Plan;
use App\Folders\Transfers\Run;
use App\Folders\Transfers\Task;
use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Copies and moves the selection of a folder comparison to its other side: tells what that would do, has the
 * workers do it once the user agrees, and then has the rows looked at again.
 */
class Transfers extends TabRuns
{
    private readonly TransferredRows $rows;

    /**
     * @param  Closure(Task): ShouldPool  $transfer  Makes the gig that copies or moves one item.
     * @param  Closure(string, list<string>): ShouldPool  $clear  Makes the gig that removes empty folders.
     * @param  float  $batchEvery  The shortest time between two calls to the listeners, in seconds.
     */
    public function __construct(
        Workspace $workspace,
        private readonly TransferQuestion $question,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $transfer,
        private readonly Closure $clear,
        private readonly float $batchEvery = 0.05,
    ) {
        // The rows hear of a change to the workspace before the runs do, as they always have.
        $this->rows = new TransferredRows($workspace);
        parent::__construct($workspace);
    }

    /**
     * Tell the user what copying or moving a tab's selection to a side would do, and do it if they agree.
     */
    public function ask(Tab $tab, Action $action, Side $to): void
    {
        $comparison = $tab->content;

        if ($this->question->isAsking() || $comparison->isRunning()) {
            return;
        }

        $comparison->notify(null);

        if ($comparison->tree->base($to) === '') {
            $comparison->notify('Nothing can be copied or moved to the '.$to->word().' side: it has no folder yet.');
            $this->workspace->touch($tab);

            return;
        }

        if (Place::overlap($comparison->tree->leftPath, $comparison->tree->rightPath)) {
            $comparison->notify('Nothing can be copied or moved here: the two folders are the same, or one is inside the other.');
            $this->workspace->touch($tab);

            return;
        }

        $counter = new TransferCounter($this->workspace, $tab, $this->loop, $action, $to);
        $counter->start();

        $this->question->ask($counter, function (?Plan $plan) use ($tab, $comparison, $counter): void {
            $counter->stop();

            if (! is_null($plan) && $tab->content === $comparison && ! $comparison->isRunning()) {
                $this->start($tab, $plan);
            }
        });
    }

    /**
     * Carry out a plan that the user has agreed to.
     */
    private function start(Tab $tab, Plan $plan): void
    {
        $run = new Run($plan, $this->pool, $this->loop, $this->transfer, $this->clear, batchEvery: $this->batchEvery);

        $this->follow($tab, new TransferRun($run), $run);
        $run->start();
        $this->workspace->touch($tab);
    }

    protected function over(Tab $tab, FolderComparison $comparison, ShownRun $shown): void
    {
        $this->rows->lookAgain($tab, [$shown->run]);
    }
}
