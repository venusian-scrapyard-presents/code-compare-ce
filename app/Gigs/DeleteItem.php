<?php

namespace App\Gigs;

use App\Folders\Deletion\Removal;
use App\Folders\Deletion\Task;
use App\Folders\Transfers\Outcome;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Deletes one file or link, or takes away one empty folder, in a worker.
 */
class DeleteItem implements ShouldPool
{
    public function __construct(public readonly Task $task) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): Outcome
    {
        return new Removal($this->task)->carryOut();
    }
}
