<?php

namespace App\Folders;

/**
 * The selected rows of a tree. Each row is selected on the left, on the right, or on both.
 *
 * Where a side can be given, null means both sides, as a click on the gutter does.
 */
class Selection
{
    /**
     * @var array<int, int> The selected sides of each selected row, one bit a side, by row id. It is written
     *                      only by replace(), put() and forget(), which let the kept list of rows go.
     */
    private array $selected = [];

    /** @var list<Row>|null What rows() answers, kept until the selection changes or a row leaves the tree. */
    private ?array $rows = null;

    /** How many rows had left the tree when that list was made. */
    private int $departures = 0;

    /** The row a range extends from, and the sides it was selected on. */
    private ?int $anchor = null;

    private int $anchorSides = 0;

    private ?int $current = null;

    /**
     * @var array<int, int>|null What was selected before the group that is being swiped was begun, or null
     *                           when a swipe selects a range and nothing else.
     */
    private ?array $before = null;

    /** Whether that group is taken out of the selection. */
    private bool $removes = false;

    public function __construct(private readonly Tree $tree) {}

    /**
     * Whether a row is selected on a side, or on any side when none is given.
     */
    public function has(Row $row, ?Side $side = null): bool
    {
        return (($this->selected[$row->id] ?? 0) & $this->sides($side)) > 0;
    }

    public function isEmpty(): bool
    {
        return $this->selected === [] || ! $this->rows();
    }

    /**
     * The row last clicked or moved to, while it is in the tree.
     */
    public function current(): ?Row
    {
        return is_null($this->current) ? null : $this->tree->row($this->current);
    }

    /**
     * Select one row and nothing else.
     */
    public function select(Row $row, ?Side $side = null): void
    {
        $this->replace([$row->id => $this->sides($side)]);
        $this->before = null;
        $this->startAt($row, $side);
    }

    /**
     * Add a row on a side, with nothing of what a click on it does besides.
     */
    public function add(Row $row, Side $side): void
    {
        $this->put($row, ($this->selected[$row->id] ?? 0) | $this->sides($side));
    }

    /**
     * Begin a group at a row and side, beside what is selected: the row is added, or removed when it was
     * selected. A swipe that goes on from here adds or removes the rows it passes in the same way.
     */
    public function toggle(Row $row, ?Side $side = null): void
    {
        $sides = $this->sides($side);
        $selected = $this->selected[$row->id] ?? 0;

        $this->before = $this->selected;
        $this->removes = ($selected & $sides) === $sides;
        $this->put($row, $this->removes ? $selected & ~$sides : $selected | $sides);
        $this->startAt($row, $side);
    }

    /**
     * Select the visible rows from where the selection was started to this one, and nothing else. A
     * range that ends on the other side covers both.
     */
    public function extendTo(Row $row, ?Side $side = null): void
    {
        $this->before = null;
        $this->swipeTo($row, $side);
    }

    /**
     * Go on with the button held, from the row that was pressed to this one. After a plain press the
     * rows between them are selected and nothing else. After a group was begun they are added to what
     * was selected before it, or removed from it, and a row the swipe has left again is as it was.
     */
    public function swipeTo(Row $row, ?Side $side = null): void
    {
        $anchor = is_null($this->anchor) ? null : $this->tree->row($this->anchor);
        $from = is_null($anchor) ? null : $this->tree->positionOf($anchor);
        $to = $this->tree->positionOf($row);

        if (is_null($from) || is_null($to)) {
            // A group stays as it is when one of its ends cannot be seen; a plain range has only this row.
            if (is_null($this->before)) {
                $this->select($row, $side);
            }

            return;
        }

        $sides = $this->anchorSides | $this->sides($side);
        $this->replace($this->before ?? []);

        foreach ($this->tree->visible(min($from, $to), abs($to - $from) + 1) as $visible) {
            $selected = $this->selected[$visible->id] ?? 0;
            $this->put($visible, $this->removes && ! is_null($this->before) ? $selected & ~$sides : $selected | $sides);
        }

        $this->current = $row->id;
    }

    /**
     * Select every visible row on both sides.
     */
    public function selectAll(): void
    {
        $this->before = null;
        $selected = [];

        foreach ($this->visible() as $row) {
            $selected[$row->id] = $this->sides(null);
        }

        $this->replace($selected);
    }

    /**
     * Select every visible row that is not a folder, on both sides.
     */
    public function selectAllFiles(): void
    {
        $this->before = null;
        $selected = [];

        foreach ($this->visible() as $row) {
            if (! $row->isFolder()) {
                $selected[$row->id] = $this->sides(null);
            }
        }

        $this->replace($selected);
    }

    /**
     * Swap selected and unselected on each side of every visible row.
     */
    public function invert(): void
    {
        $this->before = null;
        $before = $this->selected;
        $selected = [];

        foreach ($this->visible() as $row) {
            if (($sides = $this->sides(null) & ~($before[$row->id] ?? 0)) !== 0) {
                $selected[$row->id] = $sides;
            }
        }

        $this->replace($selected);
    }

    /**
     * Keep the selected rows, on one side only, whichever side each was selected on.
     */
    public function limitTo(Side $side): void
    {
        $this->replace(array_map(fn () => $this->sides($side), $this->selected));
        $this->anchorSides = $this->sides($side);
        $this->before = null;
    }

    /**
     * Drop the rows that cannot be seen: those in closed folders, and those the filters hide.
     */
    public function keepVisible(): void
    {
        $this->replace(array_filter(
            $this->selected,
            fn (int $id) => ! is_null($row = $this->tree->row($id)) && ! is_null($this->tree->positionOf($row)),
            ARRAY_FILTER_USE_KEY,
        ));
        $this->before = null;
    }

    /**
     * Give what is selected of rows that have left the tree to the rows that took their place. A row that
     * is not selected any more passes nothing on.
     *
     * @param  array<int, Row>  $successors  By the id of the row that has left.
     */
    public function passOn(array $successors): void
    {
        foreach ($successors as $id => $row) {
            if (isset($this->selected[$id])) {
                $this->put($row, $this->selected[$id] | ($this->selected[$row->id] ?? 0));
                $this->forget($id);
            }

            if (isset($this->before[$id])) {
                $this->before[$row->id] = $this->before[$id] | ($this->before[$row->id] ?? 0);
                unset($this->before[$id]);
            }

            $this->anchor = $this->anchor === $id ? $row->id : $this->anchor;
            $this->current = $this->current === $id ? $row->id : $this->current;
        }
    }

    public function clear(): void
    {
        $this->replace([]);
        $this->before = null;
        $this->anchor = null;
        $this->anchorSides = 0;
        $this->current = null;
    }

    /**
     * The selected rows that are still in the tree. Every command asks for them to know whether it can run,
     * so the list is made once and kept for as long as it holds.
     *
     * @return list<Row>
     */
    public function rows(): array
    {
        if (is_null($this->rows) || $this->departures !== $this->tree->departures) {
            $this->rows = [];
            $this->departures = $this->tree->departures;

            foreach ($this->selected as $id => $sides) {
                if (! is_null($row = $this->tree->row($id))) {
                    $this->rows[] = $row;
                }
            }
        }

        return $this->rows;
    }

    /**
     * The rows whose contents a command would compare, in tree order and each once. A selected folder
     * stands for everything beneath it, and the side a row is selected on makes no difference.
     *
     * @param  bool  $includeHidden  Whether rows hidden by the filters are included.
     * @return list<Row>
     */
    public function pairs(bool $includeHidden = false): array
    {
        return $this->collect(fn (Row $row) => $row->hasContentsToCompare(), $includeHidden);
    }

    /**
     * The selected folders that must be read before every pair in the selection is known.
     *
     * @return list<Row>
     */
    public function unreadFolders(bool $includeHidden = false): array
    {
        return $this->collect(
            fn (Row $row) => $row->isFolder() && ! $row->isRead && is_null($row->pair->onlySide()),
            $includeHidden,
        );
    }

    /**
     * @param  callable(Row): bool  $wanted
     * @return list<Row>
     */
    private function collect(callable $wanted, bool $includeHidden): array
    {
        $found = [];
        $this->collectFrom($this->tree->root, false, $wanted, $includeHidden, $found);

        return $found;
    }

    /**
     * @param  callable(Row): bool  $wanted
     * @param  list<Row>  $found
     */
    private function collectFrom(Row $folder, bool $isSelected, callable $wanted, bool $includeHidden, array &$found): void
    {
        foreach ($folder->children as $row) {
            if (! $includeHidden && ! $this->tree->shows($row)) {
                continue;
            }

            $rowIsSelected = $isSelected || isset($this->selected[$row->id]);

            if ($rowIsSelected && $wanted($row)) {
                $found[] = $row;
            }

            if ($row->children) {
                $this->collectFrom($row, $rowIsSelected, $wanted, $includeHidden, $found);
            }
        }
    }

    /**
     * @return list<Row>
     */
    private function visible(): array
    {
        return $this->tree->visible(0, $this->tree->visibleCount());
    }

    /**
     * @param  array<int, int>  $selected
     */
    private function replace(array $selected): void
    {
        $this->selected = $selected;
        $this->rows = null;
    }

    private function put(Row $row, int $sides): void
    {
        if ($sides === 0) {
            unset($this->selected[$row->id]);
        } else {
            $this->selected[$row->id] = $sides;
        }

        $this->rows = null;
    }

    private function forget(int $id): void
    {
        unset($this->selected[$id]);
        $this->rows = null;
    }

    private function startAt(Row $row, ?Side $side): void
    {
        $this->anchor = $row->id;
        $this->anchorSides = $this->sides($side);
        $this->current = $row->id;
    }

    /**
     * The bit of one side, or of both.
     */
    private function sides(?Side $side): int
    {
        return is_null($side) ? 0b11 : 1 << $side->value;
    }
}
