<?php

namespace App\Folders\Alterations;

/**
 * What a run of alterations does, and the words for it.
 */
enum Work
{
    case RENAME;
    case PERMISSIONS;
    case TOUCH;
    case NEW_FOLDER;

    public function title(): string
    {
        return match ($this) {
            self::RENAME => 'Rename',
            self::PERMISSIONS => 'Attributes',
            self::TOUCH => 'Touch',
            self::NEW_FOLDER => 'New Folder',
        };
    }

    public function doing(): string
    {
        return match ($this) {
            self::RENAME => 'Renaming',
            self::PERMISSIONS => 'Changing the attributes of',
            self::TOUCH => 'Changing the time of',
            self::NEW_FOLDER => 'Making',
        };
    }

    /**
     * What was done to a number of items, such as `Renamed 3 items`.
     */
    public function done(string $items): string
    {
        return match ($this) {
            self::RENAME => "Renamed {$items}",
            self::PERMISSIONS => "Changed the attributes of {$items}",
            self::TOUCH => "Changed the time of {$items}",
            self::NEW_FOLDER => "Made {$items}",
        };
    }

    /**
     * How many are under way at a time. One name can wait for another to be free, so names go one by one.
     */
    public function atOnce(): int
    {
        return $this === self::RENAME ? 1 : 4;
    }
}
