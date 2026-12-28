<?php

namespace App\Folders\Contents;

/**
 * How the contents of two files are compared.
 */
enum Method
{
    /** By the 32-bit checksums of the two files, each read in full. */
    case CRC;

    /** Byte by byte. */
    case BINARY;

    /** By bytes, and then as the text comparison would show the two files. */
    case RULES;

    /**
     * What the user reads.
     */
    public function title(): string
    {
        return match ($this) {
            self::CRC => 'CRC comparison',
            self::BINARY => 'Binary comparison',
            self::RULES => 'Rules-based comparison',
        };
    }
}
