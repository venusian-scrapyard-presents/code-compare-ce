<?php

namespace App\Text\Alignment;

use Generator;

/**
 * The default alignment: the walk from the top, then windows no larger than the skew tolerance,
 * with heavy runs of matching lines as anchors and the lines between them paired by closeness.
 */
class Standard implements Aligner
{
    public function align(Input $input): Generator
    {
        $windows = new Windows($input, new GapFiller($input, new Closeness($input)), $input->settings->skewTolerance);

        yield from FastPath::walk($input, $windows->align(...));
    }
}
