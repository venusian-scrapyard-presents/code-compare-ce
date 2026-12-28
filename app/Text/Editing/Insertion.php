<?php

namespace App\Text\Editing;

/**
 * What putting text in comes to: the change to make, and where the text will then stand.
 */
readonly class Insertion
{
    /**
     * @param  Change|null  $change  Null when nothing changes.
     * @param  Position  $caret  The end of the text put in.
     * @param  int  $firstLine  The first line that holds some of it.
     * @param  int  $lastLine  The last line that holds some of it.
     */
    public function __construct(
        public ?Change $change,
        public Position $caret,
        public int $firstLine,
        public int $lastLine,
    ) {}
}
