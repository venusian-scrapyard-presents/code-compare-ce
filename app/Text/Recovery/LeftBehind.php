<?php

namespace App\Text\Recovery;

/**
 * What runs of the app that have ended left of their unsaved text.
 */
readonly class LeftBehind
{
    /**
     * @param  list<LostComparison>  $comparisons  The oldest first.
     * @param  list<string>  $damaged  The files that could not be read, where they are kept now.
     */
    public function __construct(
        public array $comparisons = [],
        public array $damaged = [],
    ) {}
}
