<?php

namespace Tests\Fixtures;

use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\Promise;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * A pool that runs nothing. It keeps what it is given, and answers each at once with what the test says.
 */
class KeptPool implements WorkerPool
{
    /** @var list<ShouldPool> */
    public array $gigs = [];

    public mixed $answer = null;

    public function __construct(private readonly LoopInterface $loop) {}

    public function submit(ShouldPool $gig): Promise
    {
        $this->gigs[] = $gig;
        $promise = $this->loop->promise();
        $promise->resolve($this->answer);

        return $promise;
    }

    public function warm(int $count): void {}

    public function workerCount(): int
    {
        return 0;
    }

    public function shutDown(): void {}
}
