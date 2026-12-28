<?php

namespace App\Folders;

/**
 * One file, folder or link as a folder listing gives it. Nothing is opened to learn it.
 */
readonly class Entry
{
    /**
     * @param  int|null  $size  In bytes; null for a folder.
     * @param  int|float|null  $modified  A Unix time; null when the location does not give one.
     * @param  string|null  $target  Where a link points, as written in the link.
     * @param  ReadError|null  $error  Why a followed link cannot be entered.
     */
    public function __construct(
        public string $name,
        public EntryKind $kind,
        public ?int $size = null,
        public int|float|null $modified = null,
        public ?string $target = null,
        public ?ReadError $error = null,
    ) {}

    /**
     * Whether another reading of the same place found the same thing.
     */
    public function equals(?self $other): bool
    {
        return ! is_null($other)
            && $this->name === $other->name
            && $this->kind === $other->kind
            && $this->size === $other->size
            && $this->modified === $other->modified
            && $this->target === $other->target
            && $this->error === $other->error;
    }
}
