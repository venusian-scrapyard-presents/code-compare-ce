<?php

namespace App\Text\Searching;

use App\Text\Side;

/**
 * The sides of a comparison a search goes through. The value is its name in the dialog.
 */
enum SearchedSides: string
{
    case BOTH = 'Both sides';
    case LEFT = 'Left side';
    case RIGHT = 'Right side';

    /**
     * @return non-empty-list<Side>
     */
    public function sides(): array
    {
        return match ($this) {
            self::BOTH => Side::cases(),
            self::LEFT => [Side::LEFT],
            self::RIGHT => [Side::RIGHT],
        };
    }
}
