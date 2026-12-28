<?php

namespace App\Sessions;

use InvalidArgumentException;

/**
 * Where a window is and how large, in points: the upper-left corner of its frame, from that of the main
 * display, and the size of what it shows.
 */
readonly class WindowFrame
{
    public function __construct(
        public int $x = 0,
        public int $y = 0,
        public int $width = 1200,
        public int $height = 800,
    ) {
        if ($width < 1 || $height < 1) {
            throw new InvalidArgumentException("A window cannot be {$width} by {$height} points.");
        }
    }
}
