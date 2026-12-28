<?php

namespace App\Text\Recovery;

use RuntimeException;

/**
 * Bytes that are not a whole record of unsaved text, as it was written.
 */
class UnreadableRecord extends RuntimeException
{
    public static function notWhole(): self
    {
        return new self('This is not a whole record of unsaved text.');
    }
}
