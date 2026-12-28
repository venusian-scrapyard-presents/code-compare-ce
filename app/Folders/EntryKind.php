<?php

namespace App\Folders;

/**
 * What an entry in a folder is. Entries pair only with entries of the same kind.
 */
enum EntryKind
{
    case FILE;
    case FOLDER;
    case LINK;

    /** A socket, device or pipe: listed, but never opened. */
    case OTHER;

    /**
     * The kind that the mode in a file's status stands for.
     */
    public static function ofMode(int $mode): self
    {
        return match ($mode & 0170000) {
            0100000 => self::FILE,
            0040000 => self::FOLDER,
            0120000 => self::LINK,
            default => self::OTHER,
        };
    }
}
