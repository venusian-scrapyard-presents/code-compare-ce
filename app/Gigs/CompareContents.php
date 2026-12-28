<?php

namespace App\Gigs;

use App\Folders\Contents\FileComparison;
use App\Folders\Contents\Method;
use App\Folders\Contents\Outcome;
use App\Text\Settings;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Compares the contents of one pair of files in a worker.
 */
class CompareContents implements ShouldPool
{
    public function __construct(
        public readonly string $left,
        public readonly string $right,
        public readonly Method $method,
        public readonly Settings $settings = new Settings,
        public readonly bool $followLinks = false,
    ) {}

    /**
     * Run the gig inside a pool worker.
     */
    public function handle(): Outcome
    {
        return new FileComparison($this->left, $this->right, $this->method, $this->settings, $this->followLinks)->compare();
    }
}
