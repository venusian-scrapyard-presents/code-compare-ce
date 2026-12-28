<?php

namespace App\Workspace;

use App\Folders\Deletion\Plan;
use App\Folders\Deletion\Run;
use App\Folders\Deletion\Task;
use App\Sessions\AppSettings;
use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Deletes the selection of a folder comparison: tells what that would take away, does it once the user
 * agrees, into the trash or for good, and then has the rows looked at again.
 */
class Deletions extends TabRuns
{
    private readonly TransferredRows $rows;

    /**
     * @param  Closure(Task): ShouldPool  $remove  Makes the gig that deletes one thing for good.
     * @param  float  $batchEvery  The shortest time between two calls to the listeners, in seconds.
     */
    public function __construct(
        Workspace $workspace,
        private readonly AppSettings $settings,
        private readonly DeleteQuestion $question,
        private readonly Trash $trash,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $remove,
        private readonly float $batchEvery = 0.05,
    ) {
        // The rows hear of a change to the workspace before the runs do, as they always have.
        $this->rows = new TransferredRows($workspace);
        parent::__construct($workspace);
    }

    /**
     * Tell the user what deleting a tab's selection would take away, and do it if they agree.
     */
    public function ask(Tab $tab): void
    {
        $comparison = $tab->content;

        if ($this->question->isAsking() || $comparison->isRunning()) {
            return;
        }

        $comparison->notify(null);
        $counter = new DeletionCounter($this->workspace, $tab, $this->loop);
        $counter->start();

        $this->question->ask(
            $counter,
            $this->trash->isThere() ? $this->settings->deletesToTrash() : null,
            function (?Plan $plan, bool $toTrash) use ($tab, $comparison, $counter): void {
                $counter->stop();

                if (is_null($plan) || $tab->content !== $comparison || $comparison->isRunning()) {
                    return;
                }

                if ($this->trash->isThere()) {
                    $this->settings->rememberDeletesToTrash($toTrash);
                }

                $this->start($tab, $plan, $toTrash && $this->trash->isThere());
            },
        );
    }

    /**
     * Carry out a plan that the user has agreed to.
     */
    private function start(Tab $tab, Plan $plan, bool $toTrash): void
    {
        $run = new Run($plan, $this->pool, $this->loop, $this->remove, $toTrash ? $this->trash->put(...) : null, batchEvery: $this->batchEvery);

        $this->follow($tab, new DeletionRun($run), $run);
        $run->start();
        $this->workspace->touch($tab);
    }

    protected function over(Tab $tab, FolderComparison $comparison, ShownRun $shown): void
    {
        $this->rows->readAgain($tab, $shown->run->plan->tree, $shown->run->folders());
    }
}
