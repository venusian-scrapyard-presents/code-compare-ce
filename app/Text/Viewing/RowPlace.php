<?php

namespace App\Text\Viewing;

/**
 * One thing in the list that is shown: a row, or the bar of hidden rows.
 */
readonly class RowPlace
{
    /**
     * @param  int  $row  The row, or the first row a bar stands for.
     * @param  float  $top  How far down it is, counted in the height of a row.
     * @param  VisibleStretch|null  $bar  The bar, or null for a row.
     */
    public function __construct(
        public int $row,
        public float $top,
        public ?VisibleStretch $bar = null,
    ) {}
}
