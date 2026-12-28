<?php

namespace App\Text\Alignment;

use Generator;

/**
 * Lines paired by position. The walk from the top comes first, so unimportant lines with no
 * counterpart are stepped over until the first important lines that do not match; from there on
 * each line meets the one at the same distance. It is the standard alignment with a window of one
 * line and without closeness.
 */
class Unaligned implements Aligner
{
    public function align(Input $input): Generator
    {
        $windows = new Windows($input, new GapFiller($input, new Closeness($input, bySimilarity: false)), 1);

        yield from FastPath::walk($input, $windows->align(...));
    }
}
