<?php

namespace App\Drawing;

use App\Folders\Side;
use App\Folders\SortColumn;

/**
 * What is at a point of the folder view.
 */
readonly class Place
{
    /**
     * @param  Side|null  $side  Null in the gutter.
     * @param  int  $position  The place in the list of the row at that height. Above the rows and below
     *                         the last one it goes on counting, which is what a drag out of them needs.
     * @param  SortColumn|null  $column  The column of a header, or the one an edge changes the width of.
     */
    public function __construct(
        public Part $part,
        public ?Side $side,
        public int $position,
        public ?SortColumn $column = null,
    ) {}
}
