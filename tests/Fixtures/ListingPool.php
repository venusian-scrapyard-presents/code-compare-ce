<?php

namespace Tests\Fixtures;

use App\Folders\Side;
use App\Gigs\ReadFolder;
use RuntimeException;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\Promise;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * A pool that lists folders of a MemoryFolders. It answers at once, or when the test says so.
 */
class ListingPool implements WorkerPool
{
    /** @var list<string> Every path asked for, in order. */
    public array $asked = [];

    /** How many workers were asked for ahead of their work. */
    public int $warmed = 0;

    public bool $holds = false;

    public bool $isBroken = false;

    /** @var array<string, Promise> */
    private array $held = [];

    public function __construct(
        private readonly LoopInterface $loop,
        public MemoryFolders $folders,
    ) {}

    public function submit(ShouldPool $gig): Promise
    {
        /** @var ReadFolder $gig */
        $this->asked[] = $gig->path;
        $promise = $this->loop->promise();

        if ($this->isBroken) {
            $promise->reject(new RuntimeException('The worker died.'));
        } elseif ($this->holds) {
            $this->held[$gig->path] = $promise;
        } else {
            $promise->resolve($this->listing($gig->path));
        }

        return $promise;
    }

    /**
     * Answer the paths being held, or only the one given.
     */
    public function release(?string $path = null): void
    {
        foreach (is_null($path) ? array_keys($this->held) : [$path] as $one) {
            $promise = $this->held[$one];
            unset($this->held[$one]);
            $promise->resolve($this->listing($one));
        }
    }

    public function warm(int $count): void
    {
        $this->warmed = $count;
    }

    public function workerCount(): int
    {
        return 0;
    }

    public function shutDown(): void {}

    private function listing(string $path): object
    {
        return $this->folders->listing(str_starts_with($path, '/left') ? Side::LEFT : Side::RIGHT, $path);
    }
}
