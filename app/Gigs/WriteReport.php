<?php

namespace App\Gigs;

use App\Text\Reporting\Order;
use App\Text\Reporting\Report;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Compares pairs of files and writes a report of them in a worker.
 */
class WriteReport implements ShouldPool
{
    public function __construct(public readonly Order $order) {}

    /**
     * Run the gig inside a pool worker.
     *
     * @return string|null Why it could not be written, or null once it is.
     */
    public function handle(): ?string
    {
        return new Report($this->order)->write();
    }
}
