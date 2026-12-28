<?php

namespace App\Gigs;

use App\Folders\Leftovers;
use App\Folders\Listing;
use App\Folders\Settings;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Reads one folder level in a worker. The app's own temporary files are not in what it gives, and it
 * removes those of them that are stale.
 */
class ReadFolder implements ShouldPool
{
    public function __construct(
        public readonly string $path,
        public readonly Settings $settings = new Settings,
        public readonly Leftovers $leftovers = new Leftovers,
    ) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): Listing
    {
        return Listing::read($this->path, $this->settings, $this->leftovers);
    }
}
