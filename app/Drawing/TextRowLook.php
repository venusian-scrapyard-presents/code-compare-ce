<?php

namespace App\Drawing;

use App\Text\Side;

/**
 * How one row of the text view looks, or the bar that stands for hidden rows.
 */
readonly class TextRowLook
{
    /**
     * @param  float  $top  How far down the list it is, counted in rows.
     * @param  bool  $isCurrent  Whether the caret is on it, on either side.
     * @param  int|null  $hidden  How many rows the bar hides, or null for a row.
     * @param  bool  $isOpen  Whether the bar's rows are shown all the same.
     */
    public function __construct(
        public float $top,
        public ?TextCellLook $left = null,
        public ?TextCellLook $right = null,
        public bool $isCurrent = false,
        public ?int $hidden = null,
        public bool $isOpen = false,
    ) {}

    public function cellOn(Side $side): ?TextCellLook
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }
}
