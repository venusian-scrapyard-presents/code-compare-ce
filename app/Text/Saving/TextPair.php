<?php

namespace App\Text\Saving;

use App\Text\Comparison;

/**
 * Two files read and compared, ready to be edited. It is plain data, so a worker can make it and
 * hand it over.
 */
readonly class TextPair
{
    /**
     * @param  int  $state  For a reload: the state of the edited comparison when it was asked for.
     * @param  int  $saves  For a reload: how often its two sides had been saved by then, together.
     */
    public function __construct(
        public Comparison $comparison,
        public TextFile $left,
        public TextFile $right,
        public int $state = 0,
        public int $saves = 0,
    ) {}
}
