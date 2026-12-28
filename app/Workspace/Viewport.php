<?php

namespace App\Workspace;

/**
 * Which part of a list of rows is on screen, counted in rows, or which part of long lines, counted in
 * points from the left. It is the tab's and not the view's, so the list is where it was when the tab is
 * shown again.
 */
class Viewport
{
    /** The row at the top, with how much of it is scrolled away. */
    public private(set) float $top = 0.0;

    /** How many rows fit. */
    public private(set) float $seen = 0.0;

    /** How many rows there are. It is no whole number where something lower than a row is among them. */
    public private(set) int|float $count = 0;

    /**
     * Take how many rows there are and how many fit, and stay within them.
     */
    public function hold(int|float $count, ?float $seen = null): void
    {
        $this->count = max(0, $count);
        $this->seen = max(0.0, $seen ?? $this->seen);
        $this->scrollTo($this->top);
    }

    /**
     * The greatest top: with it, the last row is at the bottom.
     */
    public function last(): float
    {
        return max(0.0, $this->count - $this->seen);
    }

    public function scrollTo(float $top): void
    {
        $this->top = min($this->last(), max(0.0, $top));
    }

    public function scrollBy(float $rows): void
    {
        $this->scrollTo($this->top + $rows);
    }

    /**
     * Scroll no further than it takes to show the whole of a row.
     */
    public function reveal(int $position): void
    {
        $this->revealSpan($position, $position + 1);
    }

    /**
     * Scroll no further than it takes to show what is between two places, or its beginning when all of
     * it does not fit.
     */
    public function revealSpan(float $from, float $to): void
    {
        if ($from < $this->top || $this->seen < $to - $from) {
            $this->scrollTo($from);
        } elseif ($to > $this->top + $this->seen) {
            $this->scrollTo($to - $this->seen);
        }
    }

    /**
     * How many rows Page Up and Page Down move by: one less than fit, so that one stays in sight.
     */
    public function page(): int
    {
        return max(1, (int) floor($this->seen) - 1);
    }
}
