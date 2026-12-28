<?php

namespace App\Folders\Deletion;

use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Row;
use App\Folders\Side;

/**
 * One file, link or folder that a plan deletes on a side. A folder is deleted only whole: everything the
 * folders showed in it is deleted with it, and is listed inside it.
 */
readonly class Item
{
    /** How many files, links and folders it comes to, itself among them. */
    public int $count;

    /** The bytes in its files. */
    public int $total;

    /**
     * @param  string  $path  Beneath the base folder of its side, with `/` between names.
     * @param  Entry  $entry  What the folders showed there. Only that is deleted.
     * @param  int  $bytes  Of the file; 0 for anything else.
     * @param  list<Item>  $inside  What a folder holds, each folder after what is in it.
     * @param  string|null  $problem  Why it cannot be deleted, when that is known beforehand.
     */
    public function __construct(
        public Row $row,
        public Side $side,
        public EntryKind $kind,
        public string $path,
        public Entry $entry,
        public int $bytes = 0,
        public array $inside = [],
        public ?string $problem = null,
    ) {
        $this->count = 1 + array_sum(array_column($inside, 'count'));
        $this->total = $bytes + array_sum(array_column($inside, 'total'));
    }

    /**
     * It and everything inside it one by one, each folder after what is in it.
     *
     * @return list<Item>
     */
    public function each(): array
    {
        $each = [];

        foreach ($this->inside as $item) {
            array_push($each, ...$item->each());
        }

        $each[] = $this;

        return $each;
    }
}
