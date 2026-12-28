<?php

namespace App\Drawing;

use App\Text\Comparison;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\EditState;
use App\Text\LineResult;
use App\Text\Side;

/**
 * What the thumbnail of a text comparison shows at one moment.
 */
readonly class ThumbnailScene
{
    /**
     * @param  array{list<array{int, int, string}>, list<array{int, int, string}>}  $marks  What `marksOf()` gives.
     * @param  array{int, int}|null  $seen  The first and the last row on screen.
     * @param  int|null  $current  The row of the caret.
     * @param  list<array{int, int, string}>  $edits  What `editsOf()` gives.
     */
    public function __construct(
        public ThumbnailLayout $layout,
        public array $marks = [[], []],
        public ?array $seen = null,
        public ?int $current = null,
        public array $edits = [],
    ) {}

    /**
     * Where lines were edited, on either side: the first point, how many, and the colour by name. A point
     * with a line that is not saved shows that before one that is.
     *
     * @return list<array{int, int, string}>
     */
    public static function editsOf(ThumbnailLayout $layout, EditableComparison $editing): array
    {
        [$left, $right] = array_map($editing->editedLines(...), Side::cases());
        $points = $layout->points();
        $edits = [];

        if ($points === 0 || ($left === [] && $right === [])) {
            return $edits;
        }

        [$first] = $layout->rowsOf(0);
        [, $end] = $layout->rowsOf($points - 1);
        $rows = $editing->comparison->rows($first, $end - $first);

        for ($point = 0; $point < $points; $point++) {
            [$from, $to] = $layout->rowsOf($point);
            $color = null;

            for ($index = $from - $first; $index < $to - $first; $index++) {
                $row = $rows[$index];
                $states = [
                    is_null($row->left) ? null : $left[$row->left] ?? null,
                    is_null($row->right) ? null : $right[$row->right] ?? null,
                ];

                if ($states[0] === EditState::EDITED || $states[1] === EditState::EDITED) {
                    $color = 'line-edited';

                    break;
                }

                $color = $states === [null, null] ? $color : 'line-saved';
            }

            $last = array_key_last($edits);

            if (! is_null($color) && ! is_null($last) && $edits[$last][0] + $edits[$last][1] === $point && $edits[$last][2] === $color) {
                $edits[$last][1]++;
            } elseif (! is_null($color)) {
                $edits[] = [$point, 1, $color];
            }
        }

        return $edits;
    }

    /**
     * The coloured stretches of each side: the first point, how many, and the colour by name. A point that
     * stands for several rows has the strongest of them, and among equals the first.
     *
     * @return array{list<array{int, int, string}>, list<array{int, int, string}>}
     */
    public static function marksOf(ThumbnailLayout $layout, Comparison $comparison, bool $ignoringUnimportant): array
    {
        $marks = [[], []];
        $points = $layout->points();

        if ($points === 0) {
            return $marks;
        }

        [$first] = $layout->rowsOf(0);
        [, $end] = $layout->rowsOf($points - 1);
        $rows = $comparison->rows($first, $end - $first);

        for ($point = 0; $point < $points; $point++) {
            [$from, $to] = $layout->rowsOf($point);
            $strongest = [null, null];

            for ($index = $from - $first; $index < $to - $first; $index++) {
                $row = $rows[$index];
                $isImportant = $row->result === LineResult::IMPORTANT;

                if (! $isImportant && ($ignoringUnimportant || $row->result === LineResult::SAME || $row->result === LineResult::UNKNOWN)) {
                    continue;
                }

                $isOrphan = is_null($row->left) || is_null($row->right);

                foreach ([$row->left, $row->right] as $side => $line) {
                    if (! is_null($line) && (is_null($strongest[$side]) || ($isImportant && ! $strongest[$side][0]))) {
                        $strongest[$side] = [$isImportant, $isOrphan];
                    }
                }
            }

            foreach ($strongest as $side => $found) {
                if (is_null($found)) {
                    continue;
                }

                $color = 'thumbnail-'.($found[0] ? 'important' : 'unimportant').($found[1] ? '-orphan' : '');
                $last = array_key_last($marks[$side]);

                if (! is_null($last) && $marks[$side][$last][0] + $marks[$side][$last][1] === $point && $marks[$side][$last][2] === $color) {
                    $marks[$side][$last][1]++;
                } else {
                    $marks[$side][] = [$point, 1, $color];
                }
            }
        }

        return $marks;
    }

    /**
     * @return list<array{int, int, string}>
     */
    public function marksOn(Side $side): array
    {
        return $this->marks[$side === Side::LEFT ? 0 : 1];
    }
}
