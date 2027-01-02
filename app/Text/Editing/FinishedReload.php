<?php

namespace App\Text\Editing;

use App\Text\RowRuns;
use App\Text\Document;
use App\Text\Saving\TextFile;
use App\Text\Settings;
use App\Text\Side;

/**
 * One side as it was read again, and the alignment of the whole pair with it, to be given to the
 * comparison that asked. It is plain data.
 */
readonly class FinishedReload
{
    /**
     * @param  TextFile  $file  The side's file as it was found.
     * @param  RowRuns  $rows  The rows of the whole pair, compared.
     * @param  int  $state  The state of the comparison when this was asked for.
     * @param  int  $saves  How often the side had been saved by then.
     */
    public function __construct(
        public Side $side,
        public TextFile $file,
        public Document $document,
        public RowRuns $rows,
        public Settings $settings,
        public int $state,
        public int $saves,
    ) {}
}
