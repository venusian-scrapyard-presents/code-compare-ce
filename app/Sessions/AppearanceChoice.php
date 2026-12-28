<?php

namespace App\Sessions;

/**
 * How the user wants the app to look, in the order the choices are shown. The values are what is stored, and
 * the toolkit's names for the same.
 */
enum AppearanceChoice: string
{
    case LIGHT = 'light';
    case DARK = 'dark';

    /** As the system is, also when that changes. */
    case SYSTEM = 'system';

    public function title(): string
    {
        return match ($this) {
            self::LIGHT => 'Light',
            self::DARK => 'Dark',
            self::SYSTEM => 'System (auto)',
        };
    }
}
