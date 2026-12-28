<?php

namespace App\Folders\Deletion;

use App\Folders\EntryKind;

/**
 * One thing to delete. It is plain data, so a worker can be handed it.
 */
readonly class Task
{
    /**
     * @param  EntryKind  $kind  What the folders showed there. A link that leads to a file is a link.
     * @param  string  $base  The base folder of its side.
     * @param  string  $path  Beneath the base folder, with `/` between names.
     * @param  int|null  $size  Of a file as the folders showed it; null for anything else.
     * @param  int|null  $modified  The file's Unix time, in whole seconds.
     */
    public function __construct(
        public EntryKind $kind,
        public string $base,
        public string $path,
        public ?int $size = null,
        public ?int $modified = null,
    ) {}

    public static function of(Item $item, string $base): self
    {
        $isFile = $item->kind === EntryKind::FILE;
        $modified = $item->entry->modified;

        return new self(
            $item->kind,
            $base,
            $item->path,
            $isFile ? $item->entry->size : null,
            $isFile && ! is_null($modified) ? (int) floor($modified) : null,
        );
    }
}
