<?php

namespace App\Text\Viewing;

/**
 * Consecutive rows that are shown, or the bar that stands for consecutive rows a filter hides.
 */
readonly class VisibleStretch
{
    /**
     * @param  int  $from  The first of its rows.
     * @param  int  $count  How many rows it has, or hides.
     * @param  float  $top  How far down it begins, counted in the height of a row.
     * @param  int  $before  How many shown rows are above it.
     * @param  bool  $isBar  Whether it is a bar.
     * @param  bool  $isOpen  Whether the rows the bar stands for are shown below it all the same.
     */
    public function __construct(
        public int $from,
        public int $count,
        public float $top,
        public int $before,
        public bool $isBar = false,
        public bool $isOpen = false,
    ) {}
}
