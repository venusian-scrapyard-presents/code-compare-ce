<?php

namespace App\Folders\Contents;

use App\Folders\Pair;
use App\Folders\Row;
use App\Folders\Runs\BatchedRun;
use App\Folders\Runs\Progress;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Tree;
use App\Text\Settings;
use Closure;
use InvalidArgumentException;
use LogicException;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * One comparison of the contents of selected pairs, done by a worker pool while the loop turns.
 *
 * Workers only report what they found. The run puts it on the tree, a batch of rows at a time, and
 * tells its listeners once for each batch.
 */
class Run extends BatchedRun
{
    public private(set) RunState $state = RunState::NOT_STARTED;

    private Selection $selection;

    private bool $includesHidden = false;

    /** @var list<Row> Selected folders that were not read when they were last looked for. */
    private array $unread = [];

    /** @var list<array{Row, int}> The rows to compare, each with the bytes it counts for. */
    private array $queue = [];

    /** The place in the queue of the next row to compare. */
    private int $next = 0;

    /** @var array<int, Row> The rows a worker has, by id, the longest under way first. */
    private array $underWay = [];

    /** @var list<array{Row, int, Pair|null, Outcome|null}> What has ended since the last batch: the row, its bytes, the pair that was compared, and the outcome. */
    private array $ended = [];

    /** @var array<int, Outcome> By row id. */
    private array $outcomes = [];

    /** @var list<Row> */
    private array $failures = [];

    /** @var array<string, int> How many pairs ended with each result, by its name. */
    private array $counts = [];

    private int $done = 0;

    private int $bytesDone = 0;

    private ?int $bytesTotal = null;

    /**
     * @param  Closure(string, string, Method, Settings, bool): ShouldPool  $gig  Makes the gig that compares
     *                                                                            two paths and gives an outcome.
     *                                                                            The last argument is whether
     *                                                                            links are followed.
     * @param  Closure(): mixed  $readFolders  Called when the run has asked the tree for folders. The caller
     *                                         then answers the tree's `nextReads()`, and calls `foldersRead()`
     *                                         as listings arrive.
     * @param  Settings  $settings  How a rules-based comparison aligns and judges text.
     * @param  int  $atOnce  The most pairs being compared at a time: one less than the processor has cores,
     *                       and four at the most, is a good number.
     * @param  float  $batchEvery  The shortest time between two batches of rows, in seconds.
     */
    public function __construct(
        private readonly Tree $tree,
        public readonly Method $method,
        WorkerPool $pool,
        LoopInterface $loop,
        private readonly Closure $gig,
        private readonly Closure $readFolders,
        private readonly Settings $settings = new Settings,
        int $atOnce = 4,
        float $batchEvery = 0.05,
    ) {
        if ($atOnce < 1) {
            throw new InvalidArgumentException("At least one pair is compared at a time, not {$atOnce}.");
        }

        parent::__construct($pool, $loop, $atOnce, $batchEvery);
    }

    /**
     * Compare every pair the selection stands for now. Selected folders that are not read are read first.
     *
     * @param  bool  $includeHidden  Whether rows hidden by the filters are compared too.
     */
    public function start(Selection $selection, bool $includeHidden = false): void
    {
        if ($this->state !== RunState::NOT_STARTED) {
            throw new LogicException('A run is started once.');
        }

        $this->state = RunState::READING;
        $this->selection = clone $selection;
        $this->includesHidden = $includeHidden;
        $this->begun();
        $this->foldersRead();
    }

    /**
     * Listings have arrived in the tree. Comparing begins once nothing selected is left to read.
     */
    public function foldersRead(): void
    {
        if ($this->state !== RunState::READING) {
            return;
        }

        while ($this->unread && ! $this->isAwaited(array_last($this->unread))) {
            array_pop($this->unread);
        }

        if ($this->unread && $this->tree->isReading()) {
            return;
        }

        $this->unread = $this->selection->unreadFolders($this->includesHidden);

        if ($this->unread) {
            $this->tree->read($this->unread);
            ($this->readFolders)();

            return;
        }

        $this->beginComparing();
    }

    /**
     * Stop. Pairs that are finished keep their results, and every other row stays as it was. What a
     * worker still finds is discarded.
     */
    public function cancel(): void
    {
        if ($this->state === RunState::NOT_STARTED || $this->state->isOver()) {
            return;
        }

        $this->record();
        $this->changed += $this->underWay;
        $this->underWay = [];
        $this->end(RunState::CANCELLED);
        $this->deliverIn(0.0);
    }

    public function progress(): Progress
    {
        return new Progress(
            $this->done,
            count($this->queue),
            is_null($this->bytesTotal) ? null : $this->bytesDone,
            $this->bytesTotal,
            array_first($this->underWay)?->relativePath(Side::LEFT),
            count($this->failures),
        );
    }

    /**
     * What the run has come to so far.
     */
    public function summary(): Summary
    {
        return new Summary($this->method, $this->counts, count($this->queue), $this->seconds(), $this->state === RunState::CANCELLED);
    }

    /**
     * Whether a worker has the row's pair now.
     */
    public function isComparing(Row $row): bool
    {
        return isset($this->underWay[$row->id]);
    }

    /**
     * What this run found for a row, with the reason when there is no result. Null when it has not
     * finished the row.
     */
    public function outcome(Row $row): ?Outcome
    {
        return $this->outcomes[$row->id] ?? null;
    }

    /**
     * The rows that ended without a result, the latest last. The outcome of each says why.
     *
     * @return list<Row>
     */
    public function failures(): array
    {
        return $this->failures;
    }

    private function isAwaited(Row $folder): bool
    {
        return ! $folder->isRead && $this->tree->row($folder->id) === $folder;
    }

    private function beginComparing(): void
    {
        $this->state = RunState::COMPARING;
        $bytes = 0;

        foreach ($this->selection->pairs($this->includesHidden) as $row) {
            [$left, $right] = [$row->size(Side::LEFT), $row->size(Side::RIGHT)];
            $bytes = is_null($bytes) || is_null($left) || is_null($right) ? null : $bytes + $left + $right;
            $this->queue[] = [$row, ($left ?? 0) + ($right ?? 0)];
        }

        $this->bytesTotal = $bytes ?: null;
        $this->submit();
        $this->deliverIn(0.0);
    }

    /**
     * Give the pool as many pairs as may be under way.
     */
    private function submit(): void
    {
        while (count($this->underWay) < $this->atOnce && isset($this->queue[$this->next])) {
            [$row, $bytes] = $this->queue[$this->next++];

            // A refresh may have taken the row away, or one of its files.
            if ($this->tree->row($row->id) !== $row || ! $row->hasContentsToCompare()) {
                $this->ended[] = [$row, $bytes, null, null];

                continue;
            }

            $pair = $row->pair;

            try {
                $promise = $this->pool->submit(($this->gig)(
                    $this->tree->path($row, Side::LEFT),
                    $this->tree->path($row, Side::RIGHT),
                    $this->method,
                    $this->settings,
                    $this->tree->settings->followLinks,
                ));
            } catch (Throwable $e) {
                $this->ended[] = [$row, $bytes, $pair, $this->brokenOff($e)];

                continue;
            }

            $this->underWay[$row->id] = $this->changed[$row->id] = $row;

            $promise->then(
                fn (Outcome $outcome) => $this->arrive($row, $bytes, $pair, $outcome),
                fn (Throwable $e) => $this->arrive($row, $bytes, $pair, $this->brokenOff($e)),
            );
        }
    }

    private function brokenOff(Throwable $e): Outcome
    {
        return Outcome::failed("The comparison broke off. {$e->getMessage()}");
    }

    /**
     * Take what a worker found, and give the pool the next pair. A run that is over no longer listens.
     */
    private function arrive(Row $row, int $bytes, Pair $pair, Outcome $outcome): void
    {
        if ($this->state !== RunState::COMPARING) {
            return;
        }

        unset($this->underWay[$row->id]);
        $this->ended[] = [$row, $bytes, $pair, $outcome];

        $this->submit();
        $this->deliverIn($this->hasPairsLeft() ? $this->batchEvery : 0.0);
    }

    private function hasPairsLeft(): bool
    {
        return $this->underWay || isset($this->queue[$this->next]);
    }

    /**
     * Put what has ended since the last batch on the tree, and count it.
     */
    private function record(): void
    {
        foreach ($this->ended as [$row, $bytes, $pair, $outcome]) {
            $this->done++;
            $this->bytesDone += $bytes;

            if (is_null($outcome)) {
                continue;
            }

            if (! $this->tree->record($row, $outcome->result, $pair)) {
                $outcome = Outcome::changed();
            }

            $this->changed[$row->id] = $row;
            $this->outcomes[$row->id] = $outcome;
            $this->counts[$outcome->result->name] = ($this->counts[$outcome->result->name] ?? 0) + 1;

            if (! is_null($outcome->problem)) {
                $this->failures[] = $row;
            }
        }

        $this->ended = [];
    }

    private function end(RunState $state): void
    {
        $this->state = $state;
        $this->endedAt = hrtime(true);
    }

    protected function isOver(): bool
    {
        return $this->state->isOver();
    }

    /**
     * Once the loop has stopped nothing more is heard from a worker, and none may be started.
     */
    protected function loopStopped(): void
    {
        $this->cancel();
    }

    /**
     * Record a batch before the listeners are told of it, and end the run when that was the last.
     */
    protected function beforeTelling(): void
    {
        $this->record();

        if ($this->state === RunState::COMPARING && ! $this->hasPairsLeft()) {
            $this->end(RunState::FINISHED);
        }
    }
}
