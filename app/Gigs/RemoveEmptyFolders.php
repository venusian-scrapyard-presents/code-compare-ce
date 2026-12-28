<?php

namespace App\Gigs;

use App\Folders\Transfers\FolderRemoval;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;

/**
 * Removes in a worker the folders that a move has emptied.
 */
class RemoveEmptyFolders implements ShouldPool
{
    /**
     * @param  list<string>  $folders  Paths beneath the base folder, each folder before those in it.
     */
    public function __construct(
        public readonly string $base,
        public readonly array $folders,
    ) {}

    /**
     * Run the gig inside a pool worker.
     *
     * @return array<string, string> Why a folder could not be removed, by its path.
     */
    public function handle(): array
    {
        return new FolderRemoval($this->base, $this->folders)->carryOut();
    }
}
