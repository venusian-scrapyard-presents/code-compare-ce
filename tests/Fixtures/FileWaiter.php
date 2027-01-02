<?php

namespace Tests\Fixtures;

use Voyager\Contracts\IOPools\Wake;
use Voyager\Contracts\IOPools\WakeReason;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\IOPools\Waiter\Wakes\FileChange;

/**
 * A way for the loop to wait that hears of a changed file from the test, not from the system.
 */
class FileWaiter extends StreamSelectWaiterBackend
{
    /** @var list<string> What was done with each watch, in order, such as `watch a.txt` and `let go a.txt`. */
    public array $log = [];

    /** @var array<string, array<string, FileChange>> The watches, by their paths and owners. */
    private array $watches = [];

    /** @var array<string, true> The paths of files that changed since the last wait. */
    private array $changed = [];

    public function change(string $path): void
    {
        $this->changed[$path] = true;
    }

    public function supports(WakeReason $kind): bool
    {
        return $kind === WakeReason::FILE_CHANGE || parent::supports($kind);
    }

    public function add(string $owner, Wake $wake): void
    {
        if (! $wake instanceof FileChange) {
            parent::add($owner, $wake);

            return;
        }

        $this->watches[$wake->path][$owner] = $wake;
        $this->log[] = "watch {$wake->path}";
    }

    public function remove(string $owner, Wake $wake): void
    {
        if (! $wake instanceof FileChange) {
            parent::remove($owner, $wake);

            return;
        }

        unset($this->watches[$wake->path][$owner]);
        $this->log[] = "let go {$wake->path}";
    }

    public function wait(?int $timeout_ns): array
    {
        $fired = parent::wait($this->changed === [] ? $timeout_ns : 0);

        foreach (array_intersect_key($this->watches, $this->changed) as $wakes) {
            foreach ($wakes as $owner => $wake) {
                $fired[$owner][] = $wake;
            }
        }

        $this->changed = [];

        return $fired;
    }
}
