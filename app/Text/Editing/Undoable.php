<?php

namespace App\Text\Editing;

use App\Text\Comparison;
use App\Text\Side;

/**
 * Something a command did to the lines and the rows of a comparison, which can be taken back and made again.
 */
interface Undoable
{
    /**
     * The lines of a side that went and those that came.
     */
    public function side(Side $side): LineChange;

    public function touches(Side $side): bool;

    public function apply(Comparison $comparison): void;

    public function revert(Comparison $comparison): void;
}
