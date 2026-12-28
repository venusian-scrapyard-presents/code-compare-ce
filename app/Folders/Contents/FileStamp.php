<?php

namespace App\Folders\Contents;

/**
 * The size and time of a file at one moment, to tell later whether it has changed. Taking one opens
 * nothing.
 */
readonly class FileStamp
{
    private function __construct(
        public bool $isFile,
        public int $size,
        public int $modified,
    ) {}

    /**
     * Look at a path, or at what it links to when links are followed. Null when nothing is there.
     */
    public static function of(string $path, bool $followLinks = false): ?self
    {
        clearstatcache(true, $path);

        $stat = $followLinks ? @stat($path) : @lstat($path);

        return $stat === false
            ? null
            : new self(($stat['mode'] & 0170000) === 0100000, $stat['size'], $stat['mtime']);
    }
}
