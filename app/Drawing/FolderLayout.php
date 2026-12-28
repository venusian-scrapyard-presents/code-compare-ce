<?php

namespace App\Drawing;

use App\Folders\Side;
use App\Folders\SortColumn;
use App\Sessions\Columns;
use Surface\Contracts\Drawing\Commands\Rect;

/**
 * Where everything in the folder view is: two panes of the same columns with the gutter between them,
 * headers above, rows below. In points from the upper-left corner.
 */
readonly class FolderLayout
{
    public float $paneWidth;

    /**
     * @param  float  $top  The row at the top, with how much of it is scrolled away.
     */
    public function __construct(
        public float $width,
        public float $height,
        public Columns $columns = new Columns,
        public float $top = 0.0,
        public float $rowHeight = 20.0,
        public float $headerHeight = 22.0,
        public float $gutterWidth = 26.0,
        public float $indent = 16.0,
        public float $padding = 6.0,
    ) {
        $this->paneWidth = max(0.0, floor(($width - $gutterWidth) / 2));
    }

    /**
     * How many rows fit, in part included.
     */
    public function seen(): float
    {
        return max(0.0, ($this->height - $this->headerHeight) / $this->rowHeight);
    }

    /**
     * The places in the list of the first and the last row that show, if there are that many.
     *
     * @return array{int, int}
     */
    public function shown(): array
    {
        $first = (int) floor($this->top);

        return [$first, max($first, (int) ceil($this->top + $this->seen()) - 1)];
    }

    public function paneLeft(Side $side): float
    {
        return $side === Side::LEFT ? 0.0 : $this->paneWidth + $this->gutterWidth;
    }

    /**
     * A pane's rows.
     */
    public function pane(Side $side): Rect
    {
        return new Rect($this->paneLeft($side), $this->headerHeight, $this->paneWidth, max(0.0, $this->height - $this->headerHeight));
    }

    /**
     * The whole width of a row, from the left pane's edge to the right one's. It ends where the next
     * begins, and may reach above or below what shows.
     */
    public function row(int $position): Rect
    {
        return new Rect(0.0, $this->headerHeight + round(($position - $this->top) * $this->rowHeight), $this->width, $this->rowHeight);
    }

    /**
     * The columns of a pane that show, in order, each with where it begins and how wide it is. The name
     * has what the others leave it.
     *
     * @return list<array{SortColumn, float, float}>
     */
    public function cells(Side $side): array
    {
        $modified = $this->columns->modified ? $this->widthOf(SortColumn::MODIFIED) : 0.0;
        $size = $this->columns->size ? $this->widthOf(SortColumn::SIZE) : 0.0;

        // In a pane too narrow for them all the name keeps some room, and the last column goes first.
        $name = max(min($this->paneWidth, 120.0), $this->paneWidth - $size - $modified);
        $size = min($size, $this->paneWidth - $name);
        $modified = min($modified, $this->paneWidth - $name - $size);
        $left = $this->paneLeft($side);
        $cells = [[SortColumn::NAME, $left, $name]];

        if ($this->columns->size) {
            $cells[] = [SortColumn::SIZE, $left + $name, $size];
        }

        if ($this->columns->modified) {
            $cells[] = [SortColumn::MODIFIED, $left + $name + $size, $modified];
        }

        return $cells;
    }

    /**
     * What is at a point.
     */
    public function at(float $x, float $y): Place
    {
        $side = $this->sideAt($x);
        $position = (int) floor($this->top + ($y - $this->headerHeight) / $this->rowHeight);

        if ($y >= $this->headerHeight) {
            return new Place(Part::ROWS, $side, $position);
        }

        $cells = is_null($side) ? [] : $this->cells($side);

        foreach ($cells as [$column, $left]) {
            if ($column !== SortColumn::NAME && abs($x - $left) <= 3.0) {
                return new Place(Part::EDGE, $side, $position, $column);
            }
        }

        foreach ($cells as [$column, $left, $width]) {
            if ($x >= $left && $x < $left + $width) {
                return new Place(Part::HEADER, $side, $position, $column);
            }
        }

        return new Place(Part::BLANK_HEADER, $side, $position);
    }

    /**
     * The edges that can be dragged to change a column's width. In a pane too narrow for its columns they
     * would lie over each other, and those that do are left out.
     *
     * @return list<Rect>
     */
    public function edges(): array
    {
        $edges = [];

        foreach (Side::cases() as $side) {
            $free = $this->paneLeft($side);

            foreach ($this->cells($side) as [$column, $left]) {
                if ($column !== SortColumn::NAME && $left - 3.0 >= $free) {
                    $edges[] = new Rect($left - 3.0, 0.0, 6.0, $this->headerHeight);
                    $free = $left + 3.0;
                }
            }
        }

        return $edges;
    }

    /**
     * The side a point is on, or null in the gutter.
     */
    public function sideAt(float $x): ?Side
    {
        return match (true) {
            $x < $this->paneWidth => Side::LEFT,
            $x < $this->paneWidth + $this->gutterWidth => null,
            default => Side::RIGHT,
        };
    }

    /**
     * The nearer side, for something that must be on one.
     */
    public function nearerSide(float $x): Side
    {
        return $x < $this->paneWidth + $this->gutterWidth / 2 ? Side::LEFT : Side::RIGHT;
    }

    /**
     * Where the parts of a name begin for a row at a level: the expand control, the mark (a folder, or the
     * colour spot of a file) and the text.
     *
     * @return array{expander: float, mark: float, text: float}
     */
    public function nameParts(Side $side, int $level): array
    {
        $left = $this->paneLeft($side) + 4.0 + max(0, $level) * $this->indent;

        return ['expander' => $left, 'mark' => $left + 15.0, 'text' => $left + 35.0];
    }

    /**
     * Whether a point is on the expand control of a row at a level.
     */
    public function isOnExpander(float $x, Side $side, int $level): bool
    {
        $parts = $this->nameParts($side, $level);
        [, $left, $width] = $this->cells($side)[0];

        return $x >= $parts['expander'] - 2.0 && $x < $parts['mark'] && $x < $left + $width;
    }

    /**
     * The columns after a header's edge was dragged some way: right is narrower. Every column keeps a
     * width that can be grasped, and the name some room.
     */
    public function dragged(SortColumn $column, float $distance): Columns
    {
        $size = $this->columns->size ? $this->widthOf(SortColumn::SIZE) : 0.0;
        $modified = $this->columns->modified ? $this->widthOf(SortColumn::MODIFIED) : 0.0;
        $other = $column === SortColumn::SIZE ? $modified : $size;
        $width = $this->widthOf($column) - $distance;
        $width = (int) round(max(40.0, min($width, $this->paneWidth - $other - 120.0)));

        return new Columns(
            $this->columns->size,
            $this->columns->modified,
            $column === SortColumn::SIZE ? $width : $this->columns->sizeWidth,
            $column === SortColumn::MODIFIED ? $width : $this->columns->modifiedWidth,
        );
    }

    /**
     * A column's own width, or the one a new comparison has.
     */
    private function widthOf(SortColumn $column): float
    {
        return (float) ($column === SortColumn::SIZE
            ? $this->columns->sizeWidth ?? 90
            : $this->columns->modifiedWidth ?? 190);
    }
}
