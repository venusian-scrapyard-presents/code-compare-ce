<?php

namespace App\Text;

use InvalidArgumentException;

/**
 * One row of a comparison: a left line, a right line or both, and what comparing them found.
 */
readonly class Row
{
    /**
     * @param  int|null  $left  The number of its left line, or null where the left side has a gap.
     * @param  int|null  $right  The same for the right side.
     */
    public function __construct(
        public ?int $left,
        public ?int $right,
        public LineResult $result = LineResult::UNKNOWN,
    ) {
        if (is_null($left) && is_null($right)) {
            throw new InvalidArgumentException('A row has a line on at least one side.');
        }
    }

    public function has(Side $side): bool
    {
        return ! is_null($this->line($side));
    }

    /**
     * The number of its line on a side, or null where that side has a gap.
     */
    public function line(Side $side): ?int
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }

    /**
     * How the row is shown. Null while it has not been compared.
     */
    public function state(): ?RowState
    {
        return RowState::of($this->result, ! is_null($this->left), ! is_null($this->right));
    }
}
