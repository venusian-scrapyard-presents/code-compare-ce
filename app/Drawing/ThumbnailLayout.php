<?php

namespace App\Drawing;

/**
 * Where the rows of a comparison are in its thumbnail. Each has a point of its own while they fit. When
 * they do not, each point stands for several, or the thumbnail scrolls.
 */
readonly class ThumbnailLayout
{
    /**
     * @param  float  $height  In points.
     * @param  int  $rows  How many rows the comparison has, hidden ones included.
     * @param  bool  $scrolls  Whether every row keeps a point of its own.
     * @param  int  $top  How many rows are scrolled away at the top.
     */
    public function __construct(
        public float $height,
        public int $rows,
        public bool $scrolls = false,
        public int $top = 0,
        public float $margin = 7.0,
        public float $width = 31.0,
        public float $column = 7.0,
        public float $left = 10.0,
    ) {}

    /**
     * How many points there are for rows.
     */
    public function room(): int
    {
        return max(1, (int) floor($this->height - 2 * $this->margin));
    }

    /**
     * How many of them stand for rows.
     */
    public function points(): int
    {
        return min($this->room(), max(0, $this->rows - $this->top));
    }

    /**
     * The greatest number of rows that can be scrolled away.
     */
    public function last(): int
    {
        return $this->scrolls ? max(0, $this->rows - $this->room()) : 0;
    }

    /**
     * The rows a point stands for: the first, and the one after the last. No row is skipped, and the last
     * point has the last row.
     *
     * @return array{int, int}
     */
    public function rowsOf(int $point): array
    {
        return $this->isCompressed()
            ? [intdiv($point * $this->rows, $this->room()), intdiv(($point + 1) * $this->rows, $this->room())]
            : [$this->top + $point, $this->top + $point + 1];
    }

    /**
     * How far down a row is.
     */
    public function y(int $row): float
    {
        return $this->margin + ($this->isCompressed()
            ? (float) intdiv(($row + 1) * $this->room() - 1, $this->rows)
            : (float) ($row - $this->top));
    }

    /**
     * The row at a height, or the nearest.
     */
    public function rowAt(float $y): int
    {
        $point = max(0, min($this->points() - 1, (int) floor($y - $this->margin)));

        return max(0, min($this->rows - 1, $this->rowsOf($point)[0]));
    }

    private function isCompressed(): bool
    {
        return ! $this->scrolls && $this->rows > $this->room();
    }
}
