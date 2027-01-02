<?php

namespace App\Gigs;

use App\Text\Editing\FinishedReload;
use App\Text\Editing\PendingReload;
use App\Text\ReadFailed;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Reads one side of an open text comparison from disk again in a worker, and aligns it with the other.
 */
class ReloadSide implements ShouldPool
{
    public function __construct(public readonly PendingReload $reload) {}

    /**
     * Run the gig inside a pool worker.
     *
     * @return FinishedReload|string The side, or why the file could not be read, as a sentence to show.
     */
    public function handle(): FinishedReload|string
    {
        try {
            $reload = $this->reload->read();
            $reload->document->giveAway();

            return $reload;
        } catch (ReadFailed $failure) {
            return $failure->getMessage();
        }
    }
}
