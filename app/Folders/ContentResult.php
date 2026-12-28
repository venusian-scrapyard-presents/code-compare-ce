<?php

namespace App\Folders;

/**
 * What comparing the contents of a pair of files found.
 */
enum ContentResult
{
    case NOT_COMPARED;
    case BINARY_SAME;
    case BINARY_DIFFERENT;
    case RULES_SAME;
    case UNIMPORTANT_DIFFERENCES;
    case IMPORTANT_DIFFERENCES;

    /** The contents could not be read, which says nothing about whether they match. */
    case NOT_COMPARABLE;

    public function isMatch(): bool
    {
        return match ($this) {
            self::BINARY_SAME, self::RULES_SAME => true,
            default => false,
        };
    }

    public function isDifference(): bool
    {
        return match ($this) {
            self::BINARY_DIFFERENT, self::UNIMPORTANT_DIFFERENCES, self::IMPORTANT_DIFFERENCES => true,
            default => false,
        };
    }
}
