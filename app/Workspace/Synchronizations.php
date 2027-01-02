<?php

namespace App\Workspace;

use App\Folders\Deletion\Run as DeletionPart;
use App\Folders\Deletion\Task as DeletionTask;
use App\Folders\Sync\Direction;
use App\Folders\Sync\Plan;
use App\Folders\Sync\Run;
use App\Folders\Transfers\Place;
use App\Folders\Transfers\Run as TransferPart;
use App\Folders\Transfers\Task;
use App\Sessions\AppSettings;
use App\Workspace\Forms\SyncForm;
use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Makes the selected rows alike on both sides: tells what would be copied and deleted, does it once the user
 * agrees, and then has the rows looked at again.
 */
class Synchronizations extends TabRuns
{
    private readonly TransferredRows $rows;

    /**
     * @param  Closure(Task): ShouldPool  $transfer  Makes the gig that copies one item.
     * @param  Closure(DeletionTask): ShouldPool  $remove  Makes the gig that deletes one thing for good.
     * @param  float  $batchEvery  The shortest time between two calls to the listeners, in seconds.
     */
    public function __construct(
        Workspace $workspace,
        private readonly AppSettings $settings,
        private readonly FolderQuestion $question,
        private readonly Trash $trash,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $transfer,
        private readonly Closure $remove,
        private readonly float $batchEvery = 0.05,
    ) {
        $this->rows = new TransferredRows($workspace);
        parent::__construct($workspace);
    }

    public function ask(Tab $tab, Direction $direction): void
    {
        $folders = $tab->content;

        if ($this->question->isAsking() || $folders->isRunning()) {
            return;
        }

        $folders->notify(null);

        if (Place::overlap($folders->tree->leftPath, $folders->tree->rightPath)) {
            $folders->notify('These folders cannot be made alike: they are the same, or one is inside the other.');
            $this->workspace->touch($tab);

            return;
        }

        $counter = new SyncCounter($this->workspace, $tab, $this->loop, $direction);
        $hasTrash = $this->trash->isThere();
        $form = new SyncForm($counter, $hasTrash, $hasTrash && $this->settings->deletesToTrash());
        $counter->start();

        $this->question->ask(FolderDialog::SYNCHRONIZE, $form, function (bool $agreed) use ($tab, $folders, $counter, $form): void {
            $plan = $form->canStart() ? $form->plan() : null;
            $counter->stop();

            if ($agreed && ! is_null($plan) && $tab->content === $folders && ! $folders->isRunning()) {
                $this->start($tab, $plan, $form->toTrash && $this->trash->isThere());
            }
        });
    }

    private function start(Tab $tab, Plan $plan, bool $toTrash): void
    {
        $parts = [];

        foreach ($plan->copies as $copies) {
            if (! $copies->isEmpty()) {
                // Copying empties no folder, so there is none to take away.
                $parts[] = new TransferPart($copies, $this->pool, $this->loop, $this->transfer, fn () => null, batchEvery: $this->batchEvery);
            }
        }

        if (! $plan->deletions->isEmpty()) {
            $parts[] = new DeletionPart($plan->deletions, $this->pool, $this->loop, $this->remove, $toTrash ? $this->trash->put(...) : null, batchEvery: $this->batchEvery);
        }

        $run = new Run($plan, $parts, $this->pool, $this->loop, $this->batchEvery);

        $this->follow($tab, new SyncRun($run), $run);
        $run->start();
        $this->workspace->touch($tab);
    }

    protected function over(Tab $tab, FolderComparison $comparison, ShownRun $shown): void
    {
        $copied = array_values(array_filter($shown->run->parts, fn (object $part) => $part instanceof TransferPart));
        $deleted = array_filter($shown->run->parts, fn (object $part) => $part instanceof DeletionPart);

        $this->rows->lookAgain($tab, $copied, array_merge(...array_map(fn (DeletionPart $part) => $part->folders(), array_values($deleted))));
    }
}
