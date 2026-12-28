<?php

namespace App\Text;

/**
 * What a stretch of characters inside a row is, compared with the other side. The value orders
 * them by strength.
 */
enum Difference: int
{
    case SAME = 0;
    case UNIMPORTANT = 1;
    case IMPORTANT = 2;

    /**
     * The stronger of this and another.
     */
    public function orStronger(self $other): self
    {
        return $other->value > $this->value ? $other : $this;
    }
}
