<?php

namespace App\Text;

/**
 * A stretch of consecutive rows of a comparison, such as a difference section.
 */
readonly class RowRange
{
    /**
     * @param  int  $from  Its first row.
     * @param  int  $count  How many rows it has.
     */
    public function __construct(
        public int $from,
        public int $count,
    ) {}

    /**
     * The number of every row in it.
     *
     * @return list<int>
     */
    public function rows(): array
    {
        return $this->count > 0 ? range($this->from, $this->from + $this->count - 1) : [];
    }
}
