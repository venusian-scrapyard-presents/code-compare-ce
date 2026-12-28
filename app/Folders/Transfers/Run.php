<?php

namespace App\Folders\Transfers;

use App\Folders\Runs\Progress;
use App\Folders\EntryKind;
use App\Folders\Names;
use App\Folders\Runs\ItemRun;
use App\Folders\Runs\Stage;
use App\Folders\TemporaryName;
use Closure;
use InvalidArgumentException;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Carries out one plan with a worker pool while the loop turns, a task for each item. After a move the
 * folders it emptied are taken away, which is one more task.
 *
 * @extends ItemRun<Item, Task>
 */
class Run extends ItemRun
{
    /** @var list<Task> What workers that broke off were doing. */
    private array $brokenOff = [];

    private int $bytesDone = 0;

    /**
     * @param  Plan  $plan  One that is finished.
     * @param  Closure(Task): ShouldPool  $transfer  Makes the gig that carries out a task and gives its outcome.
     * @param  Closure(string, list<string>): ShouldPool  $clear  Makes the gig that removes those of some folders
     *                                                            that are empty, given the base folder and the
     *                                                            paths beneath it, and gives the problems by path.
     * @param  int  $atOnce  The most items under way at a time.
     * @param  float  $batchEvery  The shortest time between two calls to the listeners, in seconds.
     */
    public function __construct(
        public readonly Plan $plan,
        WorkerPool $pool,
        LoopInterface $loop,
        private readonly Closure $transfer,
        private readonly Closure $clear,
        int $atOnce = 4,
        float $batchEvery = 0.05,
    ) {
        if ($atOnce < 1) {
            throw new InvalidArgumentException("At least one item is under way at a time, not {$atOnce}.");
        }

        parent::__construct($plan->items, $pool, $loop, $atOnce, $batchEvery);
    }

    public function progress(): Progress
    {
        return new Progress(
            $this->done + $this->failed,
            count($this->items),
            $this->plan->bytes > 0 ? $this->bytesDone : null,
            $this->plan->bytes ?: null,
            array_first($this->underWay)?->from,
            $this->failed,
        );
    }

    public function summary(): Summary
    {
        return new Summary($this->plan->action, $this->done, $this->failed, count($this->items), $this->seconds(), $this->wasStopped);
    }

    /**
     * Why items could not be done, by their path, in the order of the plan.
     *
     * @return array<string, string>
     */
    public function failures(): array
    {
        $problems = [];

        foreach ($this->attempted() as [$item, $outcome]) {
            if (! $outcome->isDone()) {
                $problems[$item->from] = $outcome->problem;
            }
        }

        return $problems;
    }

    /**
     * The items that ended, done or not, each with what became of it.
     *
     * @return list<array{Item, Outcome}>
     */
    public function attempted(): array
    {
        ksort($this->outcomes);

        return array_map(fn (int $place) => [$this->items[$place], $this->outcomes[$place]], array_keys($this->outcomes));
    }

    protected function taskOf(object $item): Task
    {
        $to = $this->plan->to;

        return new Task(
            $this->plan->action,
            $item->kind,
            $this->plan->tree->base($to->other()),
            $item->from,
            $this->plan->tree->base($to),
            $item->to,
            $item->replaces,
            TemporaryName::make(),
        );
    }

    protected function gigOf(object $task): ShouldPool
    {
        return ($this->transfer)($task);
    }

    protected function brokeOff(Throwable $e): Outcome
    {
        return Outcome::failed('The '.($this->plan->action === Action::COPY ? 'copying' : 'moving')." broke off. {$e->getMessage()}");
    }

    /**
     * An item waits while a worker is at a target whose name differs from its own only in case or form,
     * which the disk may take for the same.
     */
    protected function mustWait(object $item): bool
    {
        $name = Names::composed(Names::withoutCase($item->to));

        return array_any($this->underWay, fn (Item $other) => Names::composed(Names::withoutCase($other->to)) === $name);
    }

    protected function abandoned(object $task): void
    {
        $this->brokenOff[] = $task;
        $task->discard();
    }

    protected function conclude(int $place, Outcome $outcome): void
    {
        parent::conclude($place, $outcome);
        $this->bytesDone += $this->items[$place]->bytes;
    }

    /**
     * After a move the folders it may have emptied are taken away first.
     */
    protected function finish(): void
    {
        $folders = $this->foldersToClear();

        if ($folders === []) {
            $this->end();

            return;
        }

        $this->stage = Stage::CLEARING;
        $this->clear($folders);
    }

    /**
     * The folders that the move may have emptied: those that were moved themselves, and those that something
     * was moved out of. Each comes before what is in it.
     *
     * @return list<string>
     */
    private function foldersToClear(): array
    {
        if ($this->plan->action !== Action::MOVE) {
            return [];
        }

        $folders = [];

        foreach ($this->attempted() as [$item, $outcome]) {
            if (! $outcome->isDone()) {
                continue;
            }

            $path = $item->kind === EntryKind::FOLDER ? $item->from : dirname($item->from);

            while ($path !== '.' && ! isset($folders["/{$path}"])) {
                $folders["/{$path}"] = $path;
                $path = dirname($path);
            }
        }

        uasort($folders, fn (string $one, string $other) => substr_count($one, '/') <=> substr_count($other, '/') ?: strcmp($one, $other));

        return array_values($folders);
    }

    /**
     * @param  non-empty-list<string>  $folders
     */
    private function clear(array $folders): void
    {
        $unknown = fn (Throwable $e) => $this->cleared([$folders[0] => "The folders that are empty now could not be taken away. {$e->getMessage()}"]);

        try {
            $base = $this->plan->tree->base($this->plan->to->other());
            $this->pool->submit(($this->clear)($base, $folders))->then($this->cleared(...), $unknown);
        } catch (Throwable $e) {
            $unknown($e);
        }
    }

    /**
     * A folder that is still there although it is empty was not moved. One that was not in the plan itself
     * is told of with the first item out of it.
     *
     * @param  array<string, string>  $problems  By path.
     */
    private function cleared(array $problems): void
    {
        foreach ($problems as $folder => $problem) {
            $place = array_find_key($this->items, fn (Item $item, int $place) => ($this->outcomes[$place] ?? null)?->isDone()
                && ($item->from === (string) $folder || str_starts_with($item->from, "{$folder}/")));

            if (! is_null($place)) {
                $this->outcomes[$place] = Outcome::failed($problem);
                $this->done--;
                $this->failed++;
            }
        }

        $this->end();
        $this->deliverIn(0.0);
    }

    private function end(): void
    {
        parent::finish();

        // A copy command that outlived its worker may have made its file after it was looked for.
        array_map(fn (Task $task) => $task->discard(), $this->brokenOff);
        $this->brokenOff = [];
    }
}
