<?php

namespace App\Text;

/**
 * Tells a binary file from text by the control bytes at its start. A binary file is still compared
 * as text; the answer is there so that editing one can be confirmed first.
 */
class BinaryCheck
{
    public static function isBinary(string $bytes, Encoding $encoding): bool
    {
        if ($encoding->isUtf16()) {
            return false;
        }

        $sample = substr($bytes, 0, 61_440);

        // A zero counts when the byte before it is zero too, so each run counts for one less than its length.
        $zeros = substr_count($sample, "\0") - preg_match_all('/\0++/', $sample);
        $others = preg_match_all('/[\x01-\x08\x0B\x0E-\x1F]/', $sample);
        $endOfFile = str_contains($sample, "\x1A") ? 1 : 0;

        return ($zeros + $others - $endOfFile) * 100 > strlen($sample) * 2;
    }
}
