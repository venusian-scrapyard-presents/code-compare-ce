<?php

namespace App\Text;

use InvalidArgumentException;

/**
 * How a row is shown: whether it is a difference, on which sides it has a line, and whether it matters.
 */
enum RowState
{
    case UNCHANGED;
    case LEFT_ORPHAN_UNIMPORTANT;
    case RIGHT_ORPHAN_UNIMPORTANT;
    case CHANGED_UNIMPORTANT;
    case LEFT_ORPHAN_IMPORTANT;
    case RIGHT_ORPHAN_IMPORTANT;
    case CHANGED_IMPORTANT;

    /**
     * The state of a row from its result and the sides it has a line on. Null while it has not
     * been compared.
     */
    public static function of(LineResult $result, bool $left, bool $right): ?self
    {
        if (! $left && ! $right) {
            throw new InvalidArgumentException('A row has a line on at least one side.');
        }

        return match ($result) {
            LineResult::UNKNOWN => null,
            LineResult::SAME => self::UNCHANGED,
            LineResult::UNIMPORTANT, LineResult::REPLACED => match (true) {
                ! $right => self::LEFT_ORPHAN_UNIMPORTANT,
                ! $left => self::RIGHT_ORPHAN_UNIMPORTANT,
                default => self::CHANGED_UNIMPORTANT,
            },
            LineResult::IMPORTANT => match (true) {
                ! $right => self::LEFT_ORPHAN_IMPORTANT,
                ! $left => self::RIGHT_ORPHAN_IMPORTANT,
                default => self::CHANGED_IMPORTANT,
            },
        };
    }
}
