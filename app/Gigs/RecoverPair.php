<?php

namespace App\Gigs;

use App\Text\Recovery\RecoveredPair;
use App\Text\Recovery\RecoverySource;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Reads the files of a comparison with recovered text in a worker, and compares that text with them.
 */
class RecoverPair implements ShouldPool
{
    public function __construct(public readonly RecoverySource $source) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): RecoveredPair
    {
        $recovered = $this->source->read();
        $recovered->pair->comparison->giveAway();

        return $recovered;
    }
}
