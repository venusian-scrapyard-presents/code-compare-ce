<?php

namespace App\Text\Alignment;

/**
 * A diagonal stretch of consecutive line pairs that match.
 */
readonly class Run
{
    /**
     * @param  int  $left  Its first left line.
     * @param  int  $right  Its first right line.
     * @param  int  $length  How many pairs it has.
     * @param  int  $score  The weights of its left lines, added up.
     */
    public function __construct(
        public int $left,
        public int $right,
        public int $length,
        public int $score,
    ) {}

    public static function of(int $left, int $right, int $length, Lines $weights): self
    {
        return new self($left, $right, $length, $weights->weight($left, $length));
    }

    /**
     * The left line after its last.
     */
    public function leftEnd(): int
    {
        return $this->left + $this->length;
    }

    /**
     * The right line after its last.
     */
    public function rightEnd(): int
    {
        return $this->right + $this->length;
    }

    /**
     * Whether this run is taken before another: the higher score, then the earlier start on the
     * right, then the earlier start on the left.
     */
    public function outranks(self $other): bool
    {
        return [$other->score, $this->right, $this->left] < [$this->score, $other->right, $other->left];
    }
}
