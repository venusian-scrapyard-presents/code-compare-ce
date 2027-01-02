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
    /**
     * @param  string|null  $way  The name of a `RowsOnTheWay` to tell of rows on, when somebody shows them already.
     */
    public function __construct(
        public readonly PairSource $source,
        public readonly ?string $way = null,
    ) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): OpenedPair
    {
        $opened = OpenedPair::read($this->source, is_null($this->way) ? null : RowsOnTheWay::teller($this->way));
        $opened->pair?->comparison->giveAway();

        return $opened;
    }
}
