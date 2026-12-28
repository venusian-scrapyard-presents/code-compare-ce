<?php

namespace App\Text;

/**
 * A character an encoding cannot hold, and the first place it was found.
 */
readonly class UnwritableCharacter
{
    /**
     * @param  int  $line  The line, counted from 0.
     * @param  int  $position  The byte offset into the line's text.
     */
    public function __construct(
        public string $character,
        public int $line,
        public int $position,
    ) {}
}
