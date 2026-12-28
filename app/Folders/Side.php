<?php

namespace App\Folders;

/**
 * One of the two folders being compared.
 */
enum Side: int
{
    case LEFT = 0;
    case RIGHT = 1;

    public function other(): self
    {
        return $this === self::LEFT ? self::RIGHT : self::LEFT;
    }

    /**
     * What it is called in a sentence or, with a capital, in a menu.
     */
    public function word(): string
    {
        return $this === self::LEFT ? 'left' : 'right';
    }
}
