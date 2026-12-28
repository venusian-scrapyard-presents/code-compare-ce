<?php

namespace Tests\Fixtures;

use App\Folders\ContentResult;
use App\Folders\Contents\Outcome;
use App\Gigs\CompareContents;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\Promise;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * A pool that keeps every gig until the test says how it ends. A gig is known by its left path
 * without the base folder.
 */
class HeldPool implements WorkerPool
{
    /** @var list<CompareContents> Every gig, in the order it was submitted. */
    public array $gigs = [];

    /** What submitting throws instead of taking the gig. */
    public ?Throwable $refusal = null;

    /** @var array<string, Promise> */
    private array $held = [];

    public function __construct(private readonly LoopInterface $loop) {}

    public function submit(ShouldPool $gig): Promise
    {
        if (! is_null($this->refusal)) {
            throw $this->refusal;
        }

        $this->gigs[] = $gig;

        return $this->held[substr($gig->left, strlen('/left/'))] = $this->loop->promise();
    }

    /**
     * The gigs that have not ended, oldest first.
     *
     * @return list<string>
     */
    public function held(): array
    {
        return array_map(strval(...), array_keys($this->held));
    }

    public function settle(string $name, ContentResult|Outcome|Throwable $end): void
    {
        $promise = $this->held[$name];
        unset($this->held[$name]);

        match (true) {
            $end instanceof Throwable => $promise->reject($end),
            $end instanceof ContentResult => $promise->resolve(Outcome::found($end)),
            default => $promise->resolve($end),
        };
    }

    public function warm(int $count): void {}

    public function workerCount(): int
    {
        return 0;
    }

    public function shutDown(): void {}
}
