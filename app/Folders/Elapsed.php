<?php

namespace App\Folders;

/**
 * How long something took, as the line of a result says it.
 */
class Elapsed
{
    public static function line(float $time): string
    {
        $seconds = (int) $time;

        return $seconds < 60
            ? number_format($time, 2).' seconds'
            : intdiv($seconds, 60).($seconds < 120 ? ' minute ' : ' minutes ').($seconds % 60).' seconds';
    }
}
