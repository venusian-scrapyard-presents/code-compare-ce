<?php

namespace App\Text\Searching;

use App\Text\Side;

/**
 * Where a search found something: a line of a side, and the bytes of it that match.
 */
readonly class Hit
{
    /**
     * @param  bool  $hasWrapped  Whether the search went on from the other end before it found this.
     */
    public function __construct(
        public Side $side,
        public int $line,
        public int $start,
        public int $end,
        public bool $hasWrapped = false,
    ) {}
}
