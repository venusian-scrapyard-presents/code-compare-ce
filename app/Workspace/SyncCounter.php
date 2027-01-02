<?php

namespace App\Workspace;

use App\Folders\Sync\Direction;
use App\Folders\Sync\Plan;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Makes the plan for making the selected rows alike on both sides, while the user is asked about it. The folders
 * are read again first.
 */
class SyncCounter extends Counter
{
    public function __construct(
        Workspace $workspace,
        Tab $tab,
        LoopInterface $loop,
        public readonly Direction $direction,
        int $rowsATurn = 2000,
    ) {
        parent::__construct($workspace, $tab, $loop, $rowsATurn);
    }

    /**
     * The plan the user can agree to, or null while it is being made.
     */
    public function plan(): ?Plan
    {
        return $this->isCounting() || ! $this->count->isSorted ? null : $this->count;
    }

    protected function fresh(): Plan
    {
        return new Plan($this->comparison->tree, $this->comparison->selection, $this->direction);
    }

    protected function begin(): void
    {
        $this->readAgainFirst();
    }

    protected function canCount(): bool
    {
        return ! $this->comparison->tree->isReading();
    }
}
