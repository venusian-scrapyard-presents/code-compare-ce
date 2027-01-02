<?php

namespace App\Text\Editing;

use App\Text\Alignment\Input;
use App\Text\Comparison;
use App\Text\Document;
use App\Text\RowRange;
use App\Text\Settings;

/**
 * Lines waiting to be aligned again: some rows of a comparison, or all of them. It is plain data,
 * so `find()` can be called where it was made or by a worker. What it finds goes back to the
 * comparison's `apply()`.
 */
readonly class PendingAlignment
{
    /**
     * @param  Document|list<string>  $left  The left side, or the text of each left line on the rows.
     * @param  Document|list<string>  $right
     * @param  RowRange|null  $range  The rows, or null for the whole pair.
     * @param  int  $state  The state of the comparison the lines were taken from.
     */
    public function __construct(
        public Document|array $left,
        public Document|array $right,
        public Settings $settings,
        public ?RowRange $range,
        public int $state,
    ) {}

    public function find(): FoundAlignment
    {
        if ($this->left instanceof Document) {
            return new FoundAlignment([], $this->settings, null, $this->state, Comparison::of($this->left, $this->right, $this->settings)->runs());
        }

        $blocks = $this->settings->alignment->aligner()->align(Input::ofTexts($this->left, $this->right, $this->settings));

        return new FoundAlignment(iterator_to_array($blocks, false), $this->settings, $this->range, $this->state);
    }
}
