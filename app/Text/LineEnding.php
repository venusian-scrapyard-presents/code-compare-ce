<?php

namespace App\Text;

/**
 * How a line ends. The value is the ending itself.
 */
enum LineEnding: string
{
    case WINDOWS = "\r\n";
    case UNIX = "\n";
    case MACINTOSH = "\r";

    /** A Windows ending with one carriage return too many, as some transfers leave behind. */
    case DAMAGED_WINDOWS = "\r\r\n";

    /** The end of the file. Only the last line has it, and the last line has no other. */
    case NONE = '';

    /**
     * The style this ending belongs to, which is what a new line takes from it.
     */
    public function style(): self
    {
        return $this === self::DAMAGED_WINDOWS ? self::WINDOWS : $this;
    }
}
