<?php

namespace App\Text\Viewing;

/**
 * The caret, the selection and where the text was scrolled to at one moment, to go back to with an undo.
 */
readonly class Viewpoint
{
    public Selection $selection;

    /**
     * @param  Selection  $selection  Copied, so that it stays as it is now.
     * @param  float  $top  How many rows were scrolled away at the top.
     * @param  float  $left  How many points were scrolled away of every line.
     */
    public function __construct(Selection $selection, public float $top, public float $left)
    {
        $this->selection = clone $selection;
    }
}
