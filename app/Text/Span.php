<?php

namespace App\Text;

/**
 * A stretch of a line whose characters are all of one class and carry the same two flags.
 */
readonly class Span
{
    /**
     * @param  int  $start  The position of its first character, a byte offset into the line's text.
     * @param  int  $end  The position after its last character.
     * @param  bool  $important  Whether its characters count when deciding whether lines differ.
     * @param  bool  $caseSensitive  Whether its letters must agree in case to match.
     */
    public function __construct(
        public int $start,
        public int $end,
        public CharacterClass $class,
        public bool $important,
        public bool $caseSensitive,
    ) {}
}
