<?php

namespace App\Folders\Contents;

/**
 * Counts the lines of a file from its bytes, without decoding them or holding more than a block.
 *
 * What is counted is every byte 0x0A and every byte 0x0D, with a 0x0D directly before a 0x0A as one,
 * and one more for the last line. The count is never lower than the number of lines the text engine
 * makes, whatever the encoding: each ending the engine finds has a byte of its own here. In every
 * encoding of one or more bytes a character other than UTF-16, those two bytes stand for nothing but
 * line endings. In UTF-16 a zero lies between the bytes of two endings, so they are never taken for one.
 *
 * It can be higher. In UTF-16 a carriage return and a line feed count as two, and so does a character
 * that has one of the bytes in it. In any encoding a doubled carriage return before a line feed, which
 * the engine takes as one damaged ending, counts as two.
 */
class LineCount
{
    /**
     * @param  iterable<string>  $blocks  The bytes of a file in order, cut anywhere.
     */
    public static function of(iterable $blocks): int
    {
        $lines = 1;
        $endedInReturn = false;

        foreach ($blocks as $block) {
            $lines += substr_count($block, "\n") + substr_count($block, "\r") - substr_count($block, "\r\n");
            $lines -= $endedInReturn && str_starts_with($block, "\n") ? 1 : 0;
            $endedInReturn = str_ends_with($block, "\r");
        }

        return $lines;
    }
}
