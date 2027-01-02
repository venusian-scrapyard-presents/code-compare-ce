<?php

namespace App\Text\Alignment;

/**
 * The numbers that decide an alignment. The defaults are the specified ones, and a comparison
 * uses the defaults.
 */
readonly class Tuning
{
    /**
     * @param  int  $anchorAbove  A run of matching lines is a candidate anchor when it scores more than this.
     * @param  int  $goodEnough  A run that scores this much ends the search of its window.
     * @param  int  $orphanBlock  The most lines in one block when only one side has lines left.
     * @param  int  $loneLine  What a line with nothing opposite adds to the total between anchors.
     * @param  int  $emptyMatch  The closeness of two empty lines.
     * @param  int  $neverAligned  The closeness of lines that do not match when differences are never aligned.
     * @param  int  $unmatched  The closeness of lines that do not match when closeness matching is off.
     * @param  int  $farthest  The lowest closeness two lines can have by their bytes.
     * @param  int  $emptySideNearest  The highest closeness of a line and an empty line.
     * @param  int  $nearest  The highest closeness of two lines that do not match.
     * @param  int  $repeatedLimit  Patience fills a region in one piece only with at most this many
     *                              repeated lines on the left.
     * @param  int  $sizeLimit  And only when its longer side has at most this many lines.
     * @param  int  $linesAtATime  After how many lines a side the tables of the aligned lines are let go of.
     */
    public function __construct(
        public int $anchorAbove = 500,
        public int $goodEnough = 5_000,
        public int $orphanBlock = 200,
        public int $loneLine = -20,
        public int $emptyMatch = -10,
        public int $neverAligned = -5_000,
        public int $unmatched = -18,
        public int $farthest = -40,
        public int $emptySideNearest = -11,
        public int $nearest = 25,
        public int $repeatedLimit = 1_000,
        public int $sizeLimit = 5_000,
        public int $linesAtATime = 400_000,
    ) {}
}
