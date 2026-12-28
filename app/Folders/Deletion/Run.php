<?php

namespace App\Folders\Deletion;

use App\Folders\Runs\Progress;
use App\Folders\EntryKind;
use App\Folders\Row;
use App\Folders\Runs\ItemRun;
use App\Folders\Runs\Stage;
use App\Folders\Transfers\Outcome;
use App\Folders\Transfers\TransferFailed;
use Closure;
use InvalidArgumentException;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Carries out one plan while the loop turns.
 *
 * Deleted for good, every file, link and folder is a task of its own for a worker, a folder after what is in
 * it. Put in the trash, each item of the plan goes there in one piece, a folder with what is in it, and that
 * is done here, some items each turn of the loop.
 *
 * @extends ItemRun<Item, Task>
 */
class Run extends ItemRun
{
    /** The path that is being put in the trash. */
    private ?string $current = null;

    private ?Timer $turn = null;

    /**
     * @param  Plan  $plan  One that is finished.
     * @param  Closure(Task): ShouldPool  $remove  Makes the gig that deletes one thing for good and gives its outcome.
     * @param  (Closure(string): (string|null))|null  $trash  Puts what is at a path in the system's trash, and gives
     *                                                        the reason when it could not. Null deletes for good.
     * @param  int  $atOnce  The most items with workers at a time.
     * @param  float  $batchEvery  The shortest time between two calls to the listeners, in seconds.
     * @param  int  $trashedATurn  How many items go to the trash in one turn of the loop.
     */
    public function __construct(
        public readonly Plan $plan,
        WorkerPool $pool,
        LoopInterface $loop,
        private readonly Closure $remove,
        private readonly ?Closure $trash = null,
        int $atOnce = 4,
        float $batchEvery = 0.05,
        private readonly int $trashedATurn = 25,
    ) {
        if ($atOnce < 1 || $trashedATurn < 1) {
            throw new InvalidArgumentException('At least one item is under way at a time.');
        }

        parent::__construct(
            is_null($trash) ? array_merge(...array_map(fn (Item $item) => $item->each(), $plan->items)) : $plan->items,
            $pool,
            $loop,
            $atOnce,
            $batchEvery,
        );
    }

    public function toTrash(): bool
    {
        return ! is_null($this->trash);
    }

    public function progress(): Progress
    {
        return new Progress(
            $this->done + $this->failed,
            $this->plan->count,
            null,
            null,
            array_first($this->underWay)?->path ?? $this->current,
            $this->failed,
        );
    }

    public function summary(): Summary
    {
        return new Summary($this->done, $this->failed, $this->plan->count, $this->seconds(), $this->wasStopped, $this->toTrash());
    }

    /**
     * The items that could not be deleted, each with the reason, in their order.
     *
     * @return list<array{Item, string}>
     */
    public function failures(): array
    {
        ksort($this->outcomes);
        $failures = [];

        foreach ($this->outcomes as $place => $outcome) {
            if (! $outcome->isDone()) {
                $failures[] = [$this->items[$place], $outcome->problem];
            }
        }

        return $failures;
    }

    /**
     * The folders, as rows, that something was deleted in or was meant to be: those the items of the plan are in.
     *
     * @return list<Row>
     */
    public function folders(): array
    {
        $folders = [];

        foreach ($this->plan->items as $item) {
            if (! is_null($item->row->parent)) {
                $folders[$item->row->parent->id] = $item->row->parent;
            }
        }

        usort($folders, fn (Row $one, Row $other) => $one->level <=> $other->level);

        return $folders;
    }

    protected function taskOf(object $item): Task
    {
        return Task::of($item, $this->plan->tree->base($item->side));
    }

    protected function gigOf(object $task): ShouldPool
    {
        return ($this->remove)($task);
    }

    protected function brokeOff(Throwable $e): Outcome
    {
        return Outcome::failed("The deleting broke off. {$e->getMessage()}");
    }

    /**
     * A folder waits for the workers that have something inside it.
     */
    protected function mustWait(object $item): bool
    {
        return $item->kind === EntryKind::FOLDER && array_any(
            $this->underWay,
            fn (Item $other) => $other->side === $item->side && str_starts_with($other->path, "{$item->path}/"),
        );
    }

    /**
     * An item that went to the trash in one piece counts with all that is inside it.
     */
    protected function weightOf(object $item): int
    {
        return $this->toTrash() ? $item->count : 1;
    }

    protected function advance(): void
    {
        $this->toTrash() ? $this->trashSome() : $this->handOut();
    }

    /**
     * Put the next items in the trash, and go on in the next turn of the loop when there are more.
     */
    private function trashSome(): void
    {
        $this->turn?->cancel();
        $this->turn = null;

        for ($some = 0; $some < $this->trashedATurn && $this->stage === Stage::WORKING && isset($this->items[$this->next]); $some++) {
            $place = $this->next++;
            $item = $this->items[$place];
            $this->current = $item->path;
            $this->conclude($place, is_null($item->problem) ? $this->putInTrash($item) : Outcome::failed($item->problem));
        }

        if ($this->stage === Stage::WORKING && isset($this->items[$this->next])) {
            $this->turn = $this->loop->at(0.0, function (): void {
                $this->goOn();
                $this->deliverIn($this->stage === Stage::OVER ? 0.0 : $this->batchEvery);
            });
        } else {
            $this->current = null;
        }
    }

    private function putInTrash(Item $item): Outcome
    {
        try {
            $place = new Removal($this->taskOf($item))->find();
            $problem = is_null($place) ? null : ($this->trash)($place->path);
        } catch (TransferFailed $e) {
            $problem = $e->getMessage();
        } catch (Throwable $e) {
            $problem = "It could not be moved to the Trash. {$e->getMessage()}";
        }

        return is_null($problem) ? Outcome::done() : Outcome::failed($problem);
    }
}
