<?php

namespace App\Gigs;

use App\Text\Editing\FoundAlignment;
use App\Text\Editing\PendingAlignment;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Aligns lines of an open text comparison again in a worker.
 */
class AlignText implements ShouldPool
{
    public function __construct(public readonly PendingAlignment $lines) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): FoundAlignment
    {
        return $this->lines->find();
    }
}
