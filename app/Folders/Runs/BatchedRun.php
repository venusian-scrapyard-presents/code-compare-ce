<?php

namespace App\Folders\Runs;

use App\Folders\Runs\Progress;
use App\Folders\Row;
use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;
use WeakReference;

/**
 * Work on the rows of a folder comparison that a worker pool does while the loop turns: comparing contents,
 * copying, moving, deleting.
 *
 * What every such run shares is here: who listens, the rows that changed since they were last told, when it
 * began and ended, and the telling itself, which comes in batches. Listeners are always called from the
 * loop, never from within a call to the run.
 */
abstract class BatchedRun
{
    /** @var array<int, Row> The rows that changed since the listeners were last told, by id. */
    protected array $changed = [];

    protected ?int $startedAt = null;

    protected ?int $endedAt = null;

    /** Whether the loop has stopped, after which nothing may be handed to a worker and nothing is told. */
    protected bool $isLoopOver = false;

    private ?Timer $delivery = null;

    /** Whether the listeners have heard of the end. */
    private bool $hasToldOfEnd = false;

    /** @var list<Closure(list<Row>, Progress): mixed> */
    private array $changeListeners = [];

    /** @var list<Closure(object): mixed> */
    private array $endListeners = [];

    /**
     * @param  int  $atOnce  The most that is with workers at a time.
     * @param  float  $batchEvery  The shortest time between two calls to the listeners, in seconds.
     */
    public function __construct(
        protected readonly WorkerPool $pool,
        protected readonly LoopInterface $loop,
        protected readonly int $atOnce = 4,
        protected readonly float $batchEvery = 0.05,
    ) {}

    /**
     * Hear of each batch: the rows that changed, those a worker has now included, and the progress.
     *
     * @param  Closure(list<Row>, Progress): mixed  $listener
     */
    public function onChange(Closure $listener): static
    {
        $this->changeListeners[] = $listener;

        return $this;
    }

    /**
     * Hear of the end, once, whether everything was done or the run was stopped. The listener is given the
     * run's summary.
     *
     * @param  Closure(object): mixed  $listener
     */
    public function onEnd(Closure $listener): static
    {
        $this->endListeners[] = $listener;

        return $this;
    }

    abstract public function progress(): Progress;

    /**
     * What the run has come to so far.
     */
    abstract public function summary(): object;

    /**
     * Whether nothing more will come of the run.
     */
    abstract protected function isOver(): bool;

    /**
     * What is done at the start of each telling, before the listeners are called.
     */
    protected function beforeTelling(): void {}

    /**
     * What becomes of the run when the loop stops. Nothing is heard from a worker after that.
     */
    protected function loopStopped(): void
    {
        $this->isLoopOver = true;
    }

    /**
     * Note that the run has begun, and hear of the loop's stop.
     */
    protected function begun(): void
    {
        $this->startedAt = hrtime(true);

        // The loop keeps this hook for good, so it must not keep the run.
        $run = WeakReference::create($this);
        $this->loop->onStop(static fn () => $run->get()?->loopStopped());
    }

    /**
     * How long it has taken, or took, in seconds.
     */
    protected function seconds(): float
    {
        $now = hrtime(true);

        return (($this->endedAt ?? $now) - ($this->startedAt ?? $now)) / 1e9;
    }

    /**
     * Have the loop tell the listeners after a time. What was already asked for stands, unless this is to
     * come at once.
     *
     * It goes through the loop because an exception from a listener is seen there; inside a promise it
     * would be lost.
     */
    protected function deliverIn(float $seconds): void
    {
        if ($this->isLoopOver || (! is_null($this->delivery) && $seconds > 0)) {
            return;
        }

        $this->delivery?->cancel();
        $this->delivery = $this->loop->at($seconds, $this->deliver(...));
    }

    private function deliver(): void
    {
        $this->delivery = null;
        $this->beforeTelling();

        // A listener may end the run, which then ends with a telling of its own.
        $isOver = $this->isOver();
        [$rows, $this->changed] = [array_values($this->changed), []];

        foreach ($this->changeListeners as $listener) {
            $listener($rows, $this->progress());
        }

        if ($isOver && ! $this->hasToldOfEnd) {
            $this->hasToldOfEnd = true;

            foreach ($this->endListeners as $listener) {
                $listener($this->summary());
            }
        }
    }
}
