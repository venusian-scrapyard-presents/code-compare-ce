<?php

namespace App\Text;

use InvalidArgumentException;

/**
 * Compares the two lines of a row, or judges the only one. The first rule that applies decides.
 */
readonly class LineComparer
{
    public function __construct(
        public Settings $settings = new Settings,
    ) {}

    /**
     * Compare a left and a right line. Null stands for a side with no line in the row.
     */
    public function compare(?Line $left, ?Line $right): LineResult
    {
        if (! is_null($left) && ! is_null($right)) {
            return $this->compareBoth($left, $right);
        }

        return $this->judgeOne($left ?? $right ?? throw new InvalidArgumentException('A row has a line on at least one side.'));
    }

    private function compareBoth(Line $left, Line $right): LineResult
    {
        if ($this->settings->compareLineEndings && $left->ending !== $right->ending) {
            return LineResult::IMPORTANT;
        }

        if ($left->text === $right->text) {
            return LineResult::SAME;
        }

        $importance = $this->settings->importance;

        return $importance->importantText($left->text) === $importance->importantText($right->text)
            ? LineResult::UNIMPORTANT
            : LineResult::IMPORTANT;
    }

    private function judgeOne(Line $line): LineResult
    {
        if ($this->settings->orphansAlwaysImportant) {
            return LineResult::IMPORTANT;
        }

        if ($line->text === '' && $line->ending === LineEnding::NONE) {
            return LineResult::SAME;
        }

        return $this->settings->importance->importantText($line->text) !== ''
            ? LineResult::IMPORTANT
            : LineResult::UNIMPORTANT;
    }
}
