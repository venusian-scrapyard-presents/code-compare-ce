<?php

namespace App\Text\Recovery;

use App\Text\Editing\EditableComparison;
use App\Text\Saving\TextPair;
use App\Text\Side;

/**
 * Two texts read and compared, of which one or both are recovered. It is plain data, so a worker can
 * make it and hand it over.
 */
readonly class RecoveredPair
{
    /**
     * @param  array<string, list<int>>  $unsaved  The numbers of the lines that the file does not have, by
     *                                             the name of each side with text to save.
     * @param  array<string, string>  $places  Where the file of a side that has none is to be, by its name.
     * @param  list<Side>  $locked  The sides that cannot be edited, because their file could not be read.
     * @param  list<string>  $notices  What to know before working on them, as sentences to show.
     * @param  float  $seconds  How long reading and comparing took.
     */
    public function __construct(
        public TextPair $pair,
        public array $unsaved,
        public array $places,
        public array $locked,
        public array $notices,
        public float $seconds,
    ) {}

    /**
     * The comparison to go on with, in which the recovered text is still to be saved.
     */
    public function open(): EditableComparison
    {
        $editing = new EditableComparison($this->pair);

        foreach (Side::cases() as $side) {
            if (isset($this->places[$side->name])) {
                $editing->placeAt($side, $this->places[$side->name]);
            }

            if (isset($this->unsaved[$side->name])) {
                $editing->markUnsaved($side, $this->unsaved[$side->name]);
            }
        }

        foreach ($this->locked as $side) {
            $editing->allowEditing($side, false);
        }

        return $editing;
    }
}
