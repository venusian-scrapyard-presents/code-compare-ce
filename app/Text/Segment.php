<?php

namespace App\Text;

/**
 * A stretch of a row whose characters share one outcome and one class, with the stretch it stands
 * against on the other side. Where a side has nothing opposite, its stretch is empty and marks the
 * place the other side's text would go in.
 */
readonly class Segment
{
    /**
     * @param  int  $leftStart  The position of its first left character, a byte offset into the left text.
     * @param  int  $leftEnd  The position after its last left character.
     * @param  CharacterClass|null  $leftClass  The class of its left characters, or null when it has none.
     * @param  bool  $isLineEnding  Whether it stands for the endings of the two lines and not for
     *                              text. Its positions are then the ends of the texts.
     */
    public function __construct(
        public Difference $difference,
        public int $leftStart,
        public int $leftEnd,
        public int $rightStart,
        public int $rightEnd,
        public ?CharacterClass $leftClass = null,
        public ?CharacterClass $rightClass = null,
        public bool $isLineEnding = false,
    ) {}
}
