<?php

namespace App\Text\Editing;

use App\Text\Alignment\Block;
use App\Text\RowRange;
use App\Text\RowRuns;
use App\Text\Settings;

/**
 * The alignment found for lines that were waiting for one, to be given to the comparison they came
 * from. It is plain data.
 */
readonly class FoundAlignment
{
    /**
     * @param  list<Block>  $blocks  Those of some rows. Their line numbers count from the first line of the rows.
     * @param  RowRange|null  $range  The rows, or null for the whole pair.
     * @param  int  $state  The state of the comparison the lines were taken from.
     * @param  RowRuns|null  $rows  The rows of the whole pair, compared.
     */
    public function __construct(
        public array $blocks,
        public Settings $settings,
        public ?RowRange $range,
        public int $state,
        public ?RowRuns $rows = null,
    ) {}
}
