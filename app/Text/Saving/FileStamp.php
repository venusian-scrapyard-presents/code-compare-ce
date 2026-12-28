<?php

namespace App\Text\Saving;

/**
 * The size and time of a file at one moment, to tell later whether something else has written it.
 */
readonly class FileStamp
{
    private function __construct(
        public int $size,
        public int $modified,
    ) {}

    /**
     * Look at the file at a path, or the one a link there leads to. Null when there is none.
     */
    public static function of(string $path): ?self
    {
        clearstatcache(true, $path);

        $stat = @stat($path);

        return $stat === false ? null : new self($stat['size'], $stat['mtime']);
    }

    /**
     * A stamp as it was written down earlier.
     */
    public static function remembered(int $size, int $modified): self
    {
        return new self($size, $modified);
    }

    public function equals(self $other): bool
    {
        return $this->size === $other->size && $this->modified === $other->modified;
    }
}
