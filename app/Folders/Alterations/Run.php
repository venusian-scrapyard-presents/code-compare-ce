<?php

namespace App\Folders\Alterations;

use App\Folders\Row;
use App\Folders\Runs\ItemRun;
use App\Folders\Runs\Progress;
use App\Folders\Transfers\Outcome;
use Closure;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Carries out alterations with a worker pool while the loop turns. What is in a folder comes before the folder
 * itself, since afterwards it may be somewhere else or not be reached any more.
 *
 * @extends ItemRun<Item, Alteration>
 */
class Run extends ItemRun
{
    /**
     * @param  list<Item>  $items
     * @param  Closure(Alteration): ShouldPool  $gig  Makes the gig that carries one out and gives its outcome.
     */
    public function __construct(
        public readonly Work $work,
        array $items,
        WorkerPool $pool,
        LoopInterface $loop,
        private readonly Closure $gig,
        float $batchEvery = 0.05,
    ) {
        usort($items, fn (Item $one, Item $other) => substr_count($other->alteration->path, '/') <=> substr_count($one->alteration->path, '/'));
        parent::__construct($items, $pool, $loop, $work->atOnce(), $batchEvery);
    }

    public function progress(): Progress
    {
        return new Progress($this->done + $this->failed, count($this->items), null, null, array_first($this->underWay)?->alteration->path, $this->failed);
    }

    public function summary(): Summary
    {
        return new Summary($this->work, $this->done, $this->failed, count($this->items), $this->wasStopped);
    }

    /**
     * The items that could not be done, each with the reason.
     *
     * @return list<array{Item, string}>
     */
    public function failures(): array
    {
        return array_map(fn (array $ended) => [$ended[0], $ended[1]->problem], array_values(array_filter($this->ended(), fn (array $ended) => ! $ended[1]->isDone())));
    }

    /**
     * The items that were done.
     *
     * @return list<Item>
     */
    public function done(): array
    {
        return array_column(array_filter($this->ended(), fn (array $ended) => $ended[1]->isDone()), 0);
    }

    /**
     * The folders, as rows, whose listings have changed. Those nearer the top come first.
     *
     * @return list<Row>
     */
    public function folders(): array
    {
        $folders = [];

        foreach ($this->items as $item) {
            $folder = $this->work === Work::NEW_FOLDER ? $item->row : $item->row->parent;
            $folders[$folder->id] = $folder;
        }

        usort($folders, fn (Row $one, Row $other) => $one->level <=> $other->level);

        return $folders;
    }

    protected function taskOf(object $item): Alteration
    {
        return $item->alteration;
    }

    protected function gigOf(object $task): ShouldPool
    {
        return ($this->gig)($task);
    }

    protected function brokeOff(Throwable $e): Outcome
    {
        return Outcome::failed("It broke off. {$e->getMessage()}");
    }

    /**
     * A folder waits for what is under way inside it.
     */
    protected function mustWait(object $item): bool
    {
        return array_any($this->underWay, fn (Item $other) => $other->side === $item->side
            && str_starts_with($other->alteration->path, "{$item->alteration->path}/"));
    }

    /**
     * @return list<array{Item, Outcome}>
     */
    private function ended(): array
    {
        ksort($this->outcomes);

        return array_map(fn (int $place) => [$this->items[$place], $this->outcomes[$place]], array_keys($this->outcomes));
    }
}
