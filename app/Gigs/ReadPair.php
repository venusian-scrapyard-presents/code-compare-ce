<?php

namespace App\Gigs;

use App\Text\Saving\OpenedPair;
use App\Text\Saving\PairSource;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Reads two files and compares them as text in a worker.
 */
class ReadPair implements ShouldPool
{
    public function __construct(public readonly PairSource $source) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): OpenedPair
    {
        return OpenedPair::read($this->source);
    }
}
