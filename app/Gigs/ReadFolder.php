<?php

namespace App\Gigs;

use App\Folders\Listing;
use App\Folders\Settings;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Reads one folder level in a worker.
 */
class ReadFolder implements ShouldPool
{
    public function __construct(
        public readonly string $path,
        public readonly Settings $settings = new Settings,
    ) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): Listing
    {
        return Listing::read($this->path, $this->settings);
    }
}
