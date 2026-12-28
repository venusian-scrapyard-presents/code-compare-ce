<?php

namespace App\Text;

/**
 * How much matching a line is worth when two files are aligned.
 */
enum LineWeight: int
{
    case EMPTY = 2;
    case UNIMPORTANT = 31;
    case IMPORTANT = 70;

    /**
     * The weight of a line. A priority given to the line takes the place of the usual weight,
     * except for an empty line, which is worth the same everywhere.
     */
    public static function of(string $text, bool $important, ?int $priority = null): int
    {
        return match (true) {
            $text === '' => self::EMPTY->value,
            ! is_null($priority) => $important ? 2 * $priority + 50 : $priority + 30,
            default => $important ? self::IMPORTANT->value : self::UNIMPORTANT->value,
        };
    }
}
