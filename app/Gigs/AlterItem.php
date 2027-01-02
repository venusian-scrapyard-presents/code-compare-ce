<?php

namespace App\Gigs;

use App\Folders\Alterations\Alteration;
use App\Folders\Transfers\Outcome;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Renames, makes or changes one file or folder in a worker.
 */
class AlterItem implements ShouldPool
{
    public function __construct(public readonly Alteration $alteration) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): Outcome
    {
        return $this->alteration->carryOut();
    }
}
