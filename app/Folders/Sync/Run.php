<?php

namespace App\Folders\Sync;

use App\Folders\Deletion\Run as DeletionRun;
use App\Folders\Row;
use App\Folders\Runs\BatchedRun;
use App\Folders\Runs\ItemRun;
use App\Folders\Runs\Progress;
use App\Folders\Transfers\Run as TransferRun;
use LogicException;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Carries out the copying and then the deleting that makes two folders alike, one after the other, as one run.
 * Once it is stopped, nothing that has not begun begins.
 */
class Run extends BatchedRun
{
    /** The place in the parts of the one under way. */
    private int $at = -1;

    private bool $wasStopped = false;

    /**
     * @param  list<TransferRun|DeletionRun>  $parts  Runs that have not begun. What is deleted comes last.
     */
    public function __construct(
        public readonly Plan $plan,
        public readonly array $parts,
        WorkerPool $pool,
        LoopInterface $loop,
        float $batchEvery = 0.05,
    ) {
        parent::__construct($pool, $loop, batchEvery: $batchEvery);
    }

    public function start(): void
    {
        if ($this->at >= 0) {
            throw new LogicException('A run is started once.');
        }

        $this->begun();
        $this->next();
    }

    public function stop(): void
    {
        if (! $this->isOver()) {
            $this->wasStopped = true;
            $this->current()?->stop();
        }
    }

    /**
     * The part that is under way, or null when none is.
     */
    public function current(): TransferRun|DeletionRun|null
    {
        return $this->parts[$this->at] ?? null;
    }

    public function isStopping(): bool
    {
        return $this->wasStopped && ! $this->isOver();
    }

    public function progress(): Progress
    {
        $parts = array_map(fn (ItemRun $part) => $part->progress(), $this->parts);

        return new Progress(
            array_sum(array_column($parts, 'done')),
            array_sum(array_column($parts, 'total')),
            null,
            null,
            $this->current()?->progress()->current,
            array_sum(array_column($parts, 'errors')),
        );
    }

    public function summary(): Summary
    {
        $done = fn (string $kind) => array_sum(array_map(
            fn (ItemRun $part) => $part->summary()->done,
            array_filter($this->parts, fn (ItemRun $part) => $part instanceof $kind),
        ));

        return new Summary($this->plan->direction, $done(TransferRun::class), $done(DeletionRun::class), $this->progress()->errors, $this->seconds(), $this->wasStopped);
    }

    public function isWorkingOn(Row $row): bool
    {
        return $this->current()?->isWorkingOn($row) ?? false;
    }

    protected function isOver(): bool
    {
        return $this->at >= count($this->parts);
    }

    private function next(): void
    {
        $this->at = $this->wasStopped ? count($this->parts) : $this->at + 1;
        $part = $this->current();

        if (is_null($part)) {
            $this->endedAt = hrtime(true);
            $this->deliverIn(0.0);

            return;
        }

        $part->onChange(function (array $rows): void {
            foreach ($rows as $row) {
                $this->changed[$row->id] = $row;
            }

            $this->deliverIn(0.0);
        })->onEnd(fn () => $this->next());
        $part->start();
    }
}
