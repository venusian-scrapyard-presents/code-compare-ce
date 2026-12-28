<?php

namespace App\Folders\Runs;

use App\Folders\Row;
use App\Folders\Transfers\Outcome;
use LogicException;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * A run that carries out the items of a plan one by one, each as a task for a worker: copying, moving,
 * deleting.
 *
 * Stopping lets the workers finish what they have, so every item is either done or not begun. The tree is
 * left as it is: who shows it reads the folders again.
 *
 * @template TItem of object An item of the plan. It has the `row` it belongs to, and the `problem` that is
 *                           known beforehand, if there is one.
 * @template TTask of object What a worker is given for an item.
 */
abstract class ItemRun extends BatchedRun
{
    public protected(set) Stage $stage = Stage::NOT_STARTED;

    protected bool $wasStopped = false;

    /** The place in the items of the next one. */
    protected int $next = 0;

    /** @var array<int, TItem> The items a worker has, by their place, the longest under way first. */
    protected array $underWay = [];

    /** @var array<int, Outcome> By the item's place. */
    protected array $outcomes = [];

    protected int $done = 0;

    protected int $failed = 0;

    /**
     * @param  list<TItem>  $items  What is done one by one, in its order.
     */
    public function __construct(
        protected readonly array $items,
        WorkerPool $pool,
        LoopInterface $loop,
        int $atOnce = 4,
        float $batchEvery = 0.05,
    ) {
        parent::__construct($pool, $loop, $atOnce, $batchEvery);
    }

    public function start(): void
    {
        if ($this->stage !== Stage::NOT_STARTED) {
            throw new LogicException('A run is started once.');
        }

        $this->stage = Stage::WORKING;
        $this->begun();
        $this->goOn();
        $this->deliverIn(0.0);
    }

    /**
     * Begin nothing more. The run is over when what is under way has come to its end.
     */
    public function stop(): void
    {
        if ($this->stage === Stage::WORKING) {
            $this->stage = Stage::STOPPING;
            $this->wasStopped = true;
            $this->goOn();
            $this->deliverIn(0.0);
        }
    }

    /**
     * Whether a worker has the row's file or folder now.
     */
    public function isWorkingOn(Row $row): bool
    {
        return array_any($this->underWay, fn (object $item) => $item->row === $row);
    }

    /**
     * What a worker is given for an item.
     *
     * @param  TItem  $item
     * @return TTask
     */
    abstract protected function taskOf(object $item): object;

    /**
     * The gig that carries out a task and gives its outcome.
     *
     * @param  TTask  $task
     */
    abstract protected function gigOf(object $task): ShouldPool;

    /**
     * What became of an item whose worker broke off, or that no worker could be given.
     */
    abstract protected function brokeOff(Throwable $e): Outcome;

    /**
     * Whether an item has to wait for what is under way, though a worker is free.
     *
     * @param  TItem  $item
     */
    protected function mustWait(object $item): bool
    {
        return false;
    }

    /**
     * What an item counts for among those done or failed.
     *
     * @param  TItem  $item
     */
    protected function weightOf(object $item): int
    {
        return 1;
    }

    /**
     * A worker broke off with a task, and nothing is known of what it did.
     *
     * @param  TTask  $task
     */
    protected function abandoned(object $task): void {}

    /**
     * Do what can be done now. It hands the next items to workers.
     */
    protected function advance(): void
    {
        $this->handOut();
    }

    /**
     * Nothing is under way and nothing more is to begin: the run is over.
     */
    protected function finish(): void
    {
        $this->stage = Stage::OVER;
        $this->endedAt = hrtime(true);
    }

    protected function isOver(): bool
    {
        return $this->stage === Stage::OVER;
    }

    /**
     * Do as much as may be under way, and finish when nothing is and nothing more is to begin.
     */
    protected function goOn(): void
    {
        if ($this->isLoopOver) {
            return;
        }

        $this->advance();

        $isMore = $this->stage === Stage::WORKING && isset($this->items[$this->next]);

        if (! $this->underWay && ! $isMore && in_array($this->stage, [Stage::WORKING, Stage::STOPPING], true)) {
            $this->finish();
        }
    }

    /**
     * Hand the next items to workers, as many as may be under way at a time.
     */
    protected function handOut(): void
    {
        while ($this->stage === Stage::WORKING && count($this->underWay) < $this->atOnce && isset($this->items[$this->next])) {
            $item = $this->items[$this->next];

            if ($this->mustWait($item)) {
                return;
            }

            $this->begin($this->next++, $item);
        }
    }

    /**
     * An item is over, done or not.
     */
    protected function conclude(int $place, Outcome $outcome): void
    {
        $item = $this->items[$place];
        $weight = $this->weightOf($item);

        $this->outcomes[$place] = $outcome;
        $this->changed[$item->row->id] = $item->row;
        $outcome->isDone() ? $this->done += $weight : $this->failed += $weight;
    }

    /**
     * @param  TItem  $item
     */
    private function begin(int $place, object $item): void
    {
        if (! is_null($item->problem)) {
            $this->conclude($place, Outcome::failed($item->problem));

            return;
        }

        try {
            $task = $this->taskOf($item);
            $promise = $this->pool->submit($this->gigOf($task));
        } catch (Throwable $e) {
            $this->conclude($place, $this->brokeOff($e));

            return;
        }

        $this->underWay[$place] = $item;
        $this->changed[$item->row->id] = $item->row;

        $promise->then(
            fn (Outcome $outcome) => $this->arrive($place, $outcome),
            function (Throwable $e) use ($place, $task): void {
                $this->abandoned($task);
                $this->arrive($place, $this->brokeOff($e));
            },
        );
    }

    private function arrive(int $place, Outcome $outcome): void
    {
        unset($this->underWay[$place]);
        $this->conclude($place, $outcome);
        $this->goOn();
        $this->deliverIn($this->stage === Stage::OVER ? 0.0 : $this->batchEvery);
    }
}
