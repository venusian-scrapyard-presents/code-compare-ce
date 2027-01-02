<?php

namespace App\Workspace;

use App\Folders\Transfers\Action;
use App\Folders\Transfers\FolderPlan;
use App\Folders\Transfers\Place;
use App\Folders\Transfers\Run;
use App\Folders\Transfers\Task;
use App\Workspace\Forms\FolderTransferForm;
use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Copies and moves the selection of one side to a folder the user chooses, in the same careful way as to the
 * other side.
 */
class FolderTransfers extends TabRuns
{
    private readonly TransferredRows $rows;

    /**
     * @param  Closure(Task): ShouldPool  $transfer  Makes the gig that copies or moves one item.
     * @param  Closure(string, list<string>): ShouldPool  $clear  Makes the gig that removes empty folders.
     * @param  float  $batchEvery  The shortest time between two calls to the listeners, in seconds.
     */
    public function __construct(
        Workspace $workspace,
        private readonly FolderQuestion $question,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $transfer,
        private readonly Closure $clear,
        private readonly float $batchEvery = 0.05,
    ) {
        $this->rows = new TransferredRows($workspace);
        parent::__construct($workspace);
    }

    public function ask(Tab $tab, Action $action): void
    {
        $folders = $tab->content;

        if ($this->question->isAsking() || $folders->isRunning() || is_null($from = $folders->pickedSide())) {
            return;
        }

        $folders->notify(null);
        $counter = new FolderTransferCounter($this->workspace, $tab, $this->loop, $action, $from);
        $form = new FolderTransferForm($counter);
        $counter->start();

        $this->question->ask(FolderDialog::TO_FOLDER, $form, function (bool $agreed) use ($tab, $folders, $counter, $form): void {
            $plan = $form->canStart() ? $form->plan() : null;
            $counter->stop();

            if ($agreed && ! is_null($plan) && $tab->content === $folders && ! $folders->isRunning()) {
                $this->start($tab, $plan);
            }
        });
    }

    private function start(Tab $tab, FolderPlan $plan): void
    {
        $run = new Run($plan, $this->pool, $this->loop, $this->transfer, $this->clear, batchEvery: $this->batchEvery);

        $this->follow($tab, new TransferRun($run), $run);
        $run->start();
        $this->workspace->touch($tab);
    }

    protected function over(Tab $tab, FolderComparison $comparison, ShownRun $shown): void
    {
        $target = $shown->run->plan->target();

        // The folder may be one of the comparison after all, and then it shows what has come.
        if (Place::holds($comparison->tree->leftPath, $target) || Place::holds($comparison->tree->rightPath, $target)) {
            $comparison->tree->refresh();
        }

        $this->rows->lookAgain($tab, [$shown->run]);
    }
}
