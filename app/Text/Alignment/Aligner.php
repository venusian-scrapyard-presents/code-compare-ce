<?php

namespace App\Text\Alignment;

use Generator;

/**
 * Puts the lines of two files into rows.
 */
interface Aligner
{
    /**
     * The blocks of the alignment, from the top of the files to the end. Each block is handed over
     * as soon as it is decided, so a caller can show rows before the end, and stops the work by not
     * asking for the next block.
     *
     * @return Generator<int, Block>
     */
    public function align(Input $input): Generator;
}
