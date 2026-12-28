<?php

namespace App\Folders\Deletion;

use App\Folders\Entry;
use App\Folders\Row;
use App\Folders\Side;

/**
 * The rows of one folder while a plan goes over them, and what was found in them so far.
 */
class Frame
{
    /** The place of the next row to look at. */
    public int $at = 0;

    /** Whether something on this side stays in the folder, so that the folder stays too. */
    public bool $keeps = false;

    /** @var list<Item> */
    public array $items = [];

    public int $files = 0;

    public int $folders = 0;

    public int $bytes = 0;

    /**
     * @param  list<Row>  $rows
     * @param  bool  $covers  Whether every row here is deleted without being selected itself.
     * @param  bool  $isWithinSelected  Whether a folder above these rows is selected.
     * @param  Row|null  $folder  The folder the rows are in, or null for the base folder.
     * @param  bool  $isWanted  Whether that folder is to be deleted too, if nothing in it stays.
     */
    public function __construct(
        public readonly array $rows,
        public readonly Side $side,
        public readonly bool $covers = false,
        public readonly bool $isWithinSelected = false,
        public readonly ?Row $folder = null,
        public readonly ?Entry $entry = null,
        public readonly bool $isWanted = false,
    ) {}

    /**
     * Take in what was found in a folder beneath this one.
     *
     * @param  list<Item>  $items
     */
    public function add(array $items, int $files, int $folders, int $bytes): void
    {
        foreach ($items as $item) {
            $this->items[] = $item;
        }

        $this->files += $files;
        $this->folders += $folders;
        $this->bytes += $bytes;
    }
}
