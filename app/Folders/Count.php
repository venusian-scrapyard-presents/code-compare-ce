<?php

namespace App\Folders;

/**
 * Something that is found out by going over the rows of a selection, some of them at a time, so that a
 * large tree holds nothing up.
 */
interface Count
{
    /** @var list<Row> Folders in the selection that are not read, so that what is in them is not known. */
    public array $unread { get; }

    /**
     * Look at some more rows, and tell whether that was all of them.
     */
    public function advance(int $rows): bool;
}
