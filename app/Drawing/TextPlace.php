<?php

namespace App\Drawing;

use App\Text\Side;

/**
 * What is at a point of the text view.
 */
readonly class TextPlace
{
    /**
     * @param  Side  $side  The side it is on. On the splitter it is the left one.
     * @param  float  $height  How far down the list it is, counted in rows. Above the canvas and below it
     *                         that goes on counting, which is what a drag out of it needs.
     * @param  float  $x  How far it is from the start of the line, in points, with what is scrolled away.
     * @param  bool  $isOnButtons  Whether it is in the part of the gutter that the copy buttons are in.
     */
    public function __construct(
        public TextPart $part,
        public Side $side,
        public float $height,
        public float $x,
        public bool $isOnButtons = false,
    ) {}
}
