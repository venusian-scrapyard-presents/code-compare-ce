<?php

namespace App\Drawing;

use App\Folders\ContentResult;

/**
 * What the gutter shows of a content comparison. Each result has a shape or a colour of its own.
 */
enum GutterMark
{
    case BINARY_SAME;
    case RULES_SAME;
    case UNIMPORTANT;
    case DIFFERENT;
    case FAILED;

    /** The contents are being compared. */
    case BUSY;

    /**
     * The mark of a result, or null when there is none to show.
     */
    public static function of(ContentResult $result): ?self
    {
        return match ($result) {
            ContentResult::NOT_COMPARED => null,
            ContentResult::BINARY_SAME => self::BINARY_SAME,
            ContentResult::RULES_SAME => self::RULES_SAME,
            ContentResult::UNIMPORTANT_DIFFERENCES => self::UNIMPORTANT,
            ContentResult::BINARY_DIFFERENT, ContentResult::IMPORTANT_DIFFERENCES => self::DIFFERENT,
            ContentResult::NOT_COMPARABLE => self::FAILED,
        };
    }

    /**
     * The name of its colour.
     */
    public function color(): string
    {
        return match ($this) {
            self::BINARY_SAME, self::RULES_SAME => 'result-same',
            self::UNIMPORTANT => 'result-unimportant',
            self::DIFFERENT => 'result-different',
            self::FAILED => 'result-failed',
            self::BUSY => 'expander',
        };
    }
}
