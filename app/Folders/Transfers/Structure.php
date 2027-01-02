<?php

namespace App\Folders\Transfers;

/**
 * Which of the folders above the selected items are made in the folder they are copied or moved to.
 */
enum Structure
{
    /** Those that the selected items do not have in common. */
    case RELATIVE;

    /** All of them, from the base folder on. */
    case BASE;

    /** None: the selected items are put beside each other. */
    case NONE;

    public function title(): string
    {
        return match ($this) {
            self::RELATIVE => 'Keep the folders that tell the items apart',
            self::BASE => 'Keep every folder from the base folder on',
            self::NONE => 'Put the items beside each other',
        };
    }
}
