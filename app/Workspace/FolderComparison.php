<?php

namespace App\Workspace;

use App\Folders\ContentResult;
use App\Folders\Contents\Method;
use App\Folders\Contents\Outcome;
use App\Folders\Contents\Run;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Tally;
use App\Folders\Tree;
use App\Sessions\Session;
use WeakMap;

/**
 * An open folder comparison.
 */
class FolderComparison extends Comparison
{
    /** Null until reading has begun. */
    public private(set) ?Tree $tree = null;

    /** When the tree was taken, in seconds of the machine's steady clock. */
    private float $loadedAt = 0.0;

    /** The rows a command acts on. There is one whenever there is a tree. */
    public private(set) ?Selection $selection = null;

    /** Where the rows are scrolled to. */
    public readonly Viewport $viewport;

    /** Something to tell the user that needs no answer, until the next thing they do. */
    public private(set) ?string $notice = null;

    /** @var array{Row, Side}|null What is to be compared with the next row that is clicked. */
    public ?array $comparesNext = null;

    /** @var list<ShownRun> The runs under way, oldest first, and the last ones that ended. */
    public private(set) array $runs = [];

    /** @var WeakMap<Row, array{Method, Outcome}> What the last run to compare a row found, and by which method. */
    private WeakMap $outcomes;

    public function __construct(Session $session)
    {
        parent::__construct($session);
        $this->viewport = new Viewport;
        $this->outcomes = new WeakMap;
        $this->notice = $session->isNested() ? 'One of these folders is inside the other.' : null;
    }

    /**
     * The name of the two folders when both have the same one, and otherwise the session's.
     */
    public function title(): string
    {
        $name = basename($this->session->left);

        return is_null($this->session->name) && $name !== '' && $name === basename($this->session->right)
            ? $name
            : parent::title();
    }

    public function kind(): TabKind
    {
        return TabKind::FOLDERS;
    }

    /**
     * Take a tree, with nothing selected in it.
     */
    public function load(Tree $tree): void
    {
        $this->tree = $tree;
        $this->loadedAt = hrtime(true) / 1e9;
        $this->selection = new Selection($tree);
        $this->comparesNext = null;
    }

    /**
     * How long the first rows have been waited for, in seconds, or null when nothing is waited for: there
     * is no tree, its folders are read, or rows that show are being read again.
     *
     * @param  float|null  $now  In seconds of the machine's steady clock. Null is this moment.
     */
    public function awaited(?float $now = null): ?float
    {
        $tree = $this->tree;

        return is_null($tree) || $tree->root->isRead || ! $tree->isReading() || $tree->visibleCount() > 0
            ? null
            : ($now ?? hrtime(true) / 1e9) - $this->loadedAt;
    }

    public function notify(?string $notice): void
    {
        $this->notice = $notice;
    }

    /**
     * Show a run that begins. Those that are over give way to it.
     */
    public function showRun(ShownRun $run): void
    {
        $this->runs = [...array_filter($this->runs, fn (ShownRun $shown) => ! $shown->isOver()), $run];
    }

    /**
     * Keep what a run found for some rows, so that it can be told of them.
     *
     * @param  list<Row>  $rows
     */
    public function found(array $rows, Run $run): void
    {
        foreach ($rows as $row) {
            if (! is_null($outcome = $run->outcome($row))) {
                $this->outcomes[$row] = [$run->method, $outcome];
            }
        }
    }

    /**
     * Whether a worker has the files of a row now, to compare, copy or move them.
     */
    public function isWorkingOn(Row $row): bool
    {
        return array_any($this->runs, fn (ShownRun $shown) => $shown->isWorkingOn($row));
    }

    /**
     * How the result a row has was found, and why it is no better one. Null when it has none, or one that
     * no run found.
     */
    public function noteOn(Row $row): ?string
    {
        [$method, $outcome] = $this->outcomes[$row] ?? [null, null];

        if (is_null($outcome) || $outcome->result !== $row->contentResult) {
            return null;
        }

        $found = match ($outcome->result) {
            ContentResult::NOT_COMPARED => null,
            ContentResult::BINARY_SAME => 'the files are identical',
            ContentResult::RULES_SAME => 'the texts are the same',
            ContentResult::BINARY_DIFFERENT => 'the files differ',
            ContentResult::UNIMPORTANT_DIFFERENCES => 'only unimportant differences',
            ContentResult::IMPORTANT_DIFFERENCES => 'important differences',
            ContentResult::NOT_COMPARABLE => 'could not be compared',
        };

        return is_null($found)
            ? null
            : implode("\n", array_filter(["{$method->title()}: {$found}", $outcome->problem ?? $outcome->fallback?->value]));
    }

    /**
     * What the selected files come to on a side, or with no selection the visible ones.
     */
    public function tallyOn(Side $side): Tally
    {
        return $this->tallies()[$side->value];
    }

    /**
     * The same for both sides, the left one first, counted in one pass over the rows.
     *
     * @return array{Tally, Tally}
     */
    public function tallies(): array
    {
        return $this->selection->isEmpty()
            ? Tally::ofFiles($this->tree->visible(0, $this->tree->visibleCount()))
            : Tally::ofFiles($this->selection->rows(), $this->selection);
    }

    /**
     * Read the folders again because another program may have changed them, as when the window comes back
     * to the front. Nothing is done while folders are being read or a run is under way. Whether anything
     * was asked for is returned.
     */
    public function lookAgain(): bool
    {
        if (is_null($this->tree) || $this->isWorking()) {
            return false;
        }

        $this->tree->refresh();

        return true;
    }

    /**
     * Whether there is background work to stop.
     */
    public function isWorking(): bool
    {
        return $this->tree?->isReading() || $this->isRunning();
    }

    /**
     * Whether a run of any kind is under way.
     */
    public function isRunning(): bool
    {
        return array_any($this->runs, fn (ShownRun $shown) => ! $shown->isOver());
    }

    /**
     * Whether a run of Compare Contents is under way.
     */
    public function comparesContents(): bool
    {
        return array_any($this->runs, fn (ShownRun $shown) => $shown instanceof ContentRun && ! $shown->isOver());
    }

    /**
     * Whether files are being copied, moved, deleted or changed in some other way.
     */
    public function transfers(): bool
    {
        return array_any($this->runs, fn (ShownRun $shown) => ! $shown instanceof ContentRun && ! $shown->isOver());
    }

    /**
     * Whether something is selected on a side that is there, and so could be deleted there.
     */
    public function hasSelectedOn(Side $side): bool
    {
        return $this->hasSelectedFor($side->other());
    }

    /**
     * Whether something is selected that can go to a side: it is selected on the other one, and is there.
     */
    public function hasSelectedFor(Side $to): bool
    {
        $from = $to->other();

        return ! is_null($this->selection) && array_any(
            $this->selection->rows(),
            fn (Row $row) => ! is_null($row->entry($from)) && $this->selection->has($row, $from),
        );
    }

    /**
     * What is selected and there, each row with the side it is selected on. A row that is selected on both sides
     * is in it twice.
     *
     * @return list<array{Row, Side}>
     */
    public function picked(): array
    {
        $picked = [];

        foreach ($this->selection?->rows() ?? [] as $row) {
            foreach (Side::cases() as $side) {
                if ($this->selection->has($row, $side) && ! is_null($this->tree->path($row, $side))) {
                    $picked[] = [$row, $side];
                }
            }
        }

        return $picked;
    }

    /**
     * The only side on which something is selected that is there, or null when that is none or both.
     */
    public function pickedSide(): ?Side
    {
        $sides = array_values(array_filter(Side::cases(), $this->hasSelectedOn(...)));

        return count($sides) === 1 ? $sides[0] : null;
    }

    /**
     * Stop reading folders and every run. What was found and what was copied stays.
     */
    public function stop(): void
    {
        if ($this->tree?->isReading()) {
            $this->tree->stop();
        }

        array_map(fn (ShownRun $shown) => $shown->stop(), $this->runs);
    }

    /**
     * The side a row is selected on, or null when it is both or neither.
     */
    public function sideOf(Row $row): ?Side
    {
        $left = $this->selection->has($row, Side::LEFT);

        return match (true) {
            $left === $this->selection->has($row, Side::RIGHT) => null,
            $left => Side::LEFT,
            default => Side::RIGHT,
        };
    }

    /**
     * Say that rows were hidden, by closing a folder or by a filter. They leave the selection. When that
     * leaves nothing, the folder that hides the row last moved to is selected in its place.
     */
    public function rowsHidden(): void
    {
        $current = $this->selection->current();
        $wasEmpty = $this->selection->isEmpty();
        $side = is_null($current) ? null : $this->sideOf($current);

        $this->selection->keepVisible();
        $shown = is_null($current) ? null : $this->nearestShown($current);

        if (! $wasEmpty && $this->selection->isEmpty() && ! is_null($shown)) {
            $this->selection->select($shown, $side);
        }

        $this->reveal();
    }

    /**
     * Scroll to the row last clicked or moved to, if it can be seen.
     */
    public function reveal(): void
    {
        $this->viewport->hold($this->tree->visibleCount());
        $current = $this->selection->current();
        $position = is_null($current) ? null : $this->tree->positionOf($current);

        if (! is_null($position)) {
            $this->viewport->reveal($position);
        }
    }

    /**
     * The row, or the nearest folder above it that is among the visible rows.
     */
    public function nearestShown(Row $row): ?Row
    {
        while (! is_null($row) && is_null($this->tree->positionOf($row))) {
            $row = $row->parent;
        }

        return $row;
    }
}
