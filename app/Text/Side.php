<?php

namespace App\Text;

/**
 * One of the two files of a comparison.
 */
enum Side
{
    case LEFT;
    case RIGHT;

    public function other(): self
    {
        return $this === self::LEFT ? self::RIGHT : self::LEFT;
    }
}
