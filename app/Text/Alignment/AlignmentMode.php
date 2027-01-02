<?php

namespace App\Text\Alignment;

/**
 * The ways two files can be aligned.
 */
enum AlignmentMode
{
    /** Heavy runs of matching lines as anchors, and the lines between them paired by closeness. */
    case STANDARD;

    /** Lines that occur once on each side as anchors. */
    case PATIENCE;

    /** A shortest edit script over the whole of both files. */
    case MYERS;

    /** By position. */
    case UNALIGNED;

    /**
     * What it is called where the user chooses one.
     */
    public function title(): string
    {
        return match ($this) {
            self::STANDARD => 'Standard, by runs of matching lines',
            self::PATIENCE => 'Patience, by lines that occur once on each side',
            self::MYERS => 'Myers, by the fewest lines changed (slow for long files)',
            self::UNALIGNED => 'Unaligned, by line number',
        };
    }

    public function aligner(): Aligner
    {
        return match ($this) {
            self::STANDARD => new Standard,
            self::PATIENCE => new Patience,
            self::MYERS => new Myers,
            self::UNALIGNED => new Unaligned,
        };
    }
}
