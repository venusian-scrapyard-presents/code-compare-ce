<?php

namespace App\Drawing;

/**
 * The piece of a section's bracket that is beside a row.
 */
enum Bracket
{
    case START;
    case MIDDLE;
    case END;

    /** The whole of it, beside a section of one row. */
    case SINGLE;

    public static function of(bool $isFirst, bool $isLast): self
    {
        return match (true) {
            $isFirst && $isLast => self::SINGLE,
            $isFirst => self::START,
            $isLast => self::END,
            default => self::MIDDLE,
        };
    }

    public function hasStart(): bool
    {
        return $this === self::START || $this === self::SINGLE;
    }

    public function hasEnd(): bool
    {
        return $this === self::END || $this === self::SINGLE;
    }
}
