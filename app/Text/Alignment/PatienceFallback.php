<?php

namespace App\Text\Alignment;

use App\Text\Settings;

/**
 * How patience alignment deals with a region in which no line occurs exactly once on each side.
 */
enum PatienceFallback
{
    /** All of the left lines as one block, then all of the right lines. */
    case BLOCKS;

    /** Paired from the top, and the lines one side has more as orphans. */
    case BY_POSITION;

    /** Aligned in one piece by closeness. */
    case GAP_FILLER;

    /** Aligned window by window, as the standard alignment does. */
    case WINDOWS;

    /**
     * @param  int  $repeated  How many left lines of the region have a key text that another left
     *                         line of the region has too.
     * @param  int  $longer  How many lines the longer side of the region has.
     */
    public static function for(Settings $settings, int $repeated, int $longer, Tuning $tuning = new Tuning): self
    {
        return match (true) {
            $settings->neverAlignDifferences => self::BLOCKS,
            ! $settings->closenessMatching => self::BY_POSITION,
            $repeated <= $tuning->repeatedLimit && $longer <= $tuning->sizeLimit => self::GAP_FILLER,
            default => self::WINDOWS,
        };
    }
}
