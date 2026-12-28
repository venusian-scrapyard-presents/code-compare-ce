<?php

namespace App\Gigs;

use App\Folders\Transfers\Outcome;
use App\Folders\Transfers\Task;
use App\Folders\Transfers\Transfer;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Copies or moves one file, link or folder in a worker.
 */
class TransferItem implements ShouldPool
{
    public function __construct(public readonly Task $task) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): Outcome
    {
        return new Transfer($this->task)->carryOut();
    }
}
