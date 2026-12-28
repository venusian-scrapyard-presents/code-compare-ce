<?php

namespace App\Text;

use App\Text\Alignment\AlignmentMode;
use InvalidArgumentException;

/**
 * How a text comparison aligns and judges its lines. The defaults are those of a new comparison.
 */
readonly class Settings
{
    /**
     * @param  Importance  $importance  Which characters count.
     * @param  bool  $compareLineEndings  Takes lines that end differently as an important difference.
     * @param  bool  $orphansAlwaysImportant  Takes any line on one side only as an important difference.
     *                                        The walk from the top of the files then also ends at the
     *                                        first unimportant line with no counterpart.
     * @param  bool  $ignoreUnimportant  Shows unimportant differences as no difference.
     * @param  AlignmentMode  $alignment  How the lines of the two files are put into rows.
     * @param  int  $skewTolerance  How many lines ahead the standard alignment looks for a match on
     *                              either side, from 1 to 30,000.
     * @param  bool  $closenessMatching  Pairs leftover lines by how alike they are, not by position.
     * @param  bool  $neverAlignDifferences  Never puts lines that do not match on one row. Closeness
     *                                       matching is then off.
     */
    public function __construct(
        public Importance $importance = new Importance,
        public bool $compareLineEndings = false,
        public bool $orphansAlwaysImportant = false,
        public bool $ignoreUnimportant = false,
        public AlignmentMode $alignment = AlignmentMode::STANDARD,
        public int $skewTolerance = 2_000,
        public bool $closenessMatching = true,
        public bool $neverAlignDifferences = false,
    ) {
        if ($skewTolerance < 1 || $skewTolerance > 30_000) {
            throw new InvalidArgumentException("The skew tolerance is from 1 to 30,000 lines, not {$skewTolerance}.");
        }
    }

    /**
     * A copy with the named settings changed.
     */
    public function with(Importance|AlignmentMode|bool|int ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
