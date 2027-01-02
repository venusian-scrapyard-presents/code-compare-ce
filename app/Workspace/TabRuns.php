<?php

namespace App\Workspace;

use App\Folders\Row;
use App\Folders\Runs\BatchedRun;
use Closure;

/**
 * The runs of one kind that the folder comparisons of the open tabs have under way: comparing contents,
 * copying and moving, or deleting.
 *
 * The beginning and the end of a run are announced to the workspace, since commands depend on them. What
 * comes between is told to the listeners here only, many times a second. A run whose tab is closed, or shows
 * something else, is stopped.
 */
abstract class TabRuns
{
    /** @var array<int, array{Tab, FolderComparison, ShownRun}> The runs that are not over. */
    private array $underWay = [];

    /** @var array<int, Closure(Tab): mixed> */
    private array $listeners = [];

    private int $lastListener = 0;

    /** @var list<Closure(): void> */
    private array $endListeners = [];

    public function __construct(protected readonly Workspace $workspace)
    {
        $workspace->onChange($this->heard(...));
    }

    /**
     * Hear of the progress of every run.
     *
     * @param  Closure(Tab): mixed  $listener
     * @return Closure(): void Stops it.
     */
    public function onProgress(Closure $listener): Closure
    {
        $id = ++$this->lastListener;
        $this->listeners[$id] = $listener;

        return function () use ($id): void {
            unset($this->listeners[$id]);
        };
    }

    /**
     * Hear when a run is over, that of a closed tab included.
     *
     * @param  Closure(): void  $listener
     */
    public function onEnd(Closure $listener): void
    {
        $this->endListeners[] = $listener;
    }

    /**
     * Whether a run is not over yet, that of a closed tab included.
     */
    public function areUnderWay(): bool
    {
        return $this->underWay !== [];
    }

    /**
     * Have no run begin anything more. Each is over once what is under way has come to its end.
     */
    public function stopAll(): void
    {
        array_map(fn (array $run) => $run[2]->stop(), $this->underWay);
    }

    /**
     * Show a run in the comparison of a tab, and follow it to its end. Who calls this starts the run.
     */
    protected function follow(Tab $tab, ShownRun $shown, BatchedRun $run): void
    {
        $comparison = $tab->content;

        $run->onChange(function (array $rows) use ($tab, $comparison, $shown): void {
            $this->progressed($comparison, $shown, $rows);
            array_map(fn (Closure $listener) => $listener($tab), $this->listeners);
        });
        $run->onEnd(function (object $summary) use ($tab, $comparison, $shown): void {
            unset($this->underWay[spl_object_id($shown)]);
            $shown->end($summary);

            if ($tab->content === $comparison && $this->workspace->tab($tab->id) === $tab) {
                $this->over($tab, $comparison, $shown);
            }

            array_map(fn (Closure $listener) => $listener(), $this->endListeners);
        });

        $comparison->showRun($shown);
        $this->underWay[spl_object_id($shown)] = [$tab, $comparison, $shown];
    }

    /**
     * A run is over, and its tab still shows the comparison it was begun in.
     */
    abstract protected function over(Tab $tab, FolderComparison $comparison, ShownRun $shown): void;

    /**
     * A run has gone on.
     *
     * @param  list<Row>  $rows  Those that changed.
     */
    protected function progressed(FolderComparison $comparison, ShownRun $shown, array $rows): void {}

    /**
     * Something about the tab of a run changed, and it still shows the run's comparison.
     */
    protected function tabChanged(ShownRun $shown): void {}

    private function heard(Change $change, Tab $tab): void
    {
        foreach ($this->underWay as [$of, $comparison, $shown]) {
            if ($of !== $tab) {
                continue;
            }

            // What is worked on may not be shown any more, and then nothing more of it is begun.
            if ($change === Change::CLOSED || $tab->content !== $comparison) {
                $shown->stop();
            } else {
                $this->tabChanged($shown);
            }
        }
    }
}
