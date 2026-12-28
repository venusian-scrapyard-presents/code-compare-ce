<?php

namespace App\Text;

/**
 * What comparing the two sides of a row found.
 */
enum LineResult
{
    /** Not compared yet. */
    case UNKNOWN;
    case SAME;
    case UNIMPORTANT;

    /** The lines differ only by a replacement the user allows. Nothing gives this in 0.12.0. */
    case REPLACED;
    case IMPORTANT;

    /**
     * The result as it is to be shown, moved between and filtered by. A comparison keeps the
     * result itself, so that ignoring unimportant differences can be switched without comparing again.
     */
    public function under(Settings $settings): self
    {
        return $settings->ignoreUnimportant && ($this === self::UNIMPORTANT || $this === self::REPLACED)
            ? self::SAME
            : $this;
    }
}
