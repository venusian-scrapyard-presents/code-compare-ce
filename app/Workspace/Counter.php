<?php

namespace App\Workspace;

use App\Folders\Count;
use App\Folders\Row;
use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;

/**
 * Goes over the selection of a folder comparison while the loop turns, a part of it each turn. Selected
 * folders that are not read are asked for, and all is counted again as they arrive, since what is found in
 * them decides what the filters hide.
 */
abstract class Counter
{
    /** What to show: the last count that was finished, or at first the one that is under way. */
    public private(set) Count $count;

    protected readonly FolderComparison $comparison;

    protected bool $includeHidden = false;

    /** The count that is under way. */
    private ?Count $next = null;

    private ?Timer $turn = null;

    /** Whether folders that were asked for are still to arrive. */
    private bool $awaitsFolders = false;

    /** Whether folders are being asked for now, which is itself announced as a change. */
    private bool $isAsking = false;

    /** @var list<Closure(): mixed> */
    private array $listeners = [];

    /** @var (Closure(): void)|null */
    private ?Closure $stopHearing = null;

    /**
     * @param  int  $rowsATurn  How many rows are looked at in one turn of the loop.
     */
    public function __construct(
        private readonly Workspace $workspace,
        private readonly Tab $tab,
        private readonly LoopInterface $loop,
        private readonly int $rowsATurn = 2000,
    ) {
        $this->comparison = $tab->content;
        $this->count = $this->fresh();
    }

    /**
     * A count that has not begun, of the selection as it is now.
     */
    abstract protected function fresh(): Count;

    /**
     * Hear when there is something else to show. Listeners are called from the loop.
     *
     * @param  Closure(): mixed  $listener
     */
    public function onChange(Closure $listener): void
    {
        $this->listeners[] = $listener;
    }

    public function start(): void
    {
        $this->stopHearing ??= $this->workspace->onChange(function (Change $change, Tab $tab): void {
            if ($tab === $this->tab && $this->awaitsFolders && ! $this->isAsking && $this->canCount()) {
                $this->countOn();
            }
        });

        $this->begin();
    }

    /**
     * Stop counting. Folders that were asked for are still read, as if they had been opened.
     */
    public function stop(): void
    {
        $this->turn?->cancel();

        if (! is_null($this->stopHearing)) {
            ($this->stopHearing)();
        }

        [$this->turn, $this->next, $this->awaitsFolders, $this->stopHearing] = [null, null, false, null];
    }

    /**
     * Whether what is shown may still change.
     */
    public function isCounting(): bool
    {
        return ! is_null($this->next) || $this->awaitsFolders;
    }

    /**
     * Say whether rows hidden by the filters count.
     */
    public function includeHidden(bool $include): void
    {
        if ($include !== $this->includeHidden) {
            $this->includeHidden = $include;
            $this->countAgain();
        }
    }

    /**
     * Begin the count anew, because what is counted has changed. What is shown stands until it is finished.
     */
    protected function countAgain(): void
    {
        $this->next = $this->fresh();
        $this->countOn();
    }

    protected function begin(): void
    {
        $this->next = $this->count;
        $this->countOn();
    }

    /**
     * Have what is selected read again, and count when it is there: a file may have been edited since.
     */
    protected function readAgainFirst(): void
    {
        $tree = $this->comparison->tree;
        $rows = $this->comparison->selection->rows();
        $tree->readAgain(array_map(fn (Row $row) => $row->parent, $rows));
        $tree->refresh($rows);
        $this->awaitFolders();

        if ($this->canCount()) {
            $this->countOn();
        }
    }

    /**
     * Whether it is of use to count while folders are still arriving.
     */
    protected function canCount(): bool
    {
        return true;
    }

    /**
     * Have the folders read that the tree was asked for, and count when they are there.
     */
    protected function awaitFolders(): void
    {
        $this->awaitsFolders = true;
        $this->isAsking = true;
        $this->workspace->touch($this->tab);
        $this->isAsking = false;
    }

    protected function countOn(): void
    {
        $this->next ??= $this->fresh();
        $this->turn ??= $this->loop->at(0.0, $this->countSome(...));
    }

    private function countSome(): void
    {
        $this->turn = null;

        if ($this->next->advance($this->rowsATurn)) {
            [$this->count, $this->next] = [$this->next, null];
            $this->askForFolders();
        } else {
            $this->countOn();
        }

        foreach ($this->listeners as $listener) {
            $listener();
        }
    }

    private function askForFolders(): void
    {
        if ($this->count->unread !== []) {
            $this->comparison->tree->read($this->count->unread);
            $this->awaitFolders();
        } else {
            $this->awaitsFolders = ! $this->canCount();
        }
    }
}
