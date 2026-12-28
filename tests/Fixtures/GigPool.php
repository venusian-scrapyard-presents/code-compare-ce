<?php

namespace Tests\Fixtures;

use Closure;
use RuntimeException;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\Promise;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * A pool that runs each gig here, at once or when the test says so, and hands its answer over as a
 * worker does: written out and read back.
 */
class GigPool implements WorkerPool
{
    /** @var list<ShouldPool> Every gig, in the order it was submitted. */
    public array $gigs = [];

    public bool $holds = false;

    public bool $isBroken = false;

    /** @var list<Closure(): void> */
    private array $held = [];

    public function __construct(private readonly LoopInterface $loop) {}

    public function submit(ShouldPool $gig): Promise
    {
        $this->gigs[] = $gig;
        $promise = $this->loop->promise();
        $run = fn () => $this->isBroken
            ? $promise->reject(new RuntimeException('The worker died.'))
            : $promise->resolve(unserialize(serialize($gig->handle())));

        $this->holds ? $this->held[] = $run : $run();

        return $promise;
    }

    /**
     * Run the gigs that were held, or only the oldest of them.
     */
    public function release(int $count = PHP_INT_MAX): void
    {
        $held = array_splice($this->held, 0, min($count, count($this->held)));
        array_map(fn (Closure $run) => $run(), $held);
    }

    public function warm(int $count): void {}

    public function workerCount(): int
    {
        return 0;
    }

    public function shutDown(): void {}
}
