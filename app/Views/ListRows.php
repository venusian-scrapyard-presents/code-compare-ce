<?php

namespace App\Views;

/**
 * Where the rows of a list of widgets are, when they are all of one height, so that a row chosen with the
 * keyboard can be scrolled to. Everything is in points.
 */
readonly class ListRows
{
    public function __construct(
        public int $height,
        public int $spacing,
    ) {}

    /**
     * How far down the list is to be scrolled to show a whole row, or null when it shows already.
     *
     * @param  int  $row  Its place in the list, from 0.
     * @param  int  $top  How far down the list is scrolled now.
     * @param  int  $seen  The height of what is seen of the list; 0 before it is on screen.
     */
    public function reveal(int $row, int $top, int $seen): ?int
    {
        $begin = $row * ($this->height + $this->spacing);
        $end = $begin + $this->height;

        return match (true) {
            $seen <= 0 => null,
            $begin < $top || $this->height > $seen => $begin === $top ? null : $begin,
            $end > $top + $seen => $end - $seen,
            default => null,
        };
    }
}
