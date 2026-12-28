<?php

namespace App\Folders\Transfers;

use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Row;

/**
 * One file, link or folder of a plan.
 */
readonly class Item
{
    /**
     * @param  string  $from  The path beneath the base folder it is taken from.
     * @param  string  $to  The path beneath the other base folder.
     * @param  int  $bytes  Of the file; 0 for anything else.
     * @param  Entry|null  $replaces  The file or link that is there now, or null when none is.
     * @param  string|null  $problem  Why it cannot be done, when that is known beforehand.
     */
    public function __construct(
        public Row $row,
        public EntryKind $kind,
        public string $from,
        public string $to,
        public int $bytes = 0,
        public ?Entry $replaces = null,
        public ?string $problem = null,
    ) {}
}
