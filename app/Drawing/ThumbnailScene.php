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
        $states = [];

        foreach ([[Side::LEFT, $left], [Side::RIGHT, $right]] as [$side, $edited]) {
            foreach ($edited as $line => $state) {
                $row = $editing->comparison->rowOf($side, $line);

                if ($row >= $first && $row < $end && ($states[$row] ?? null) !== EditState::EDITED) {
                    $states[$row] = $state;
                }
            }
        }

        ksort($states);
        $rows = array_keys($states);
        $next = 0;

        for ($point = 0; $point < $points; $point++) {
            [$from, $to] = $layout->rowsOf($point);
            $color = null;

            for (; isset($rows[$next]) && $rows[$next] < $to; $next++) {
                $color = $color === 'line-edited' || $states[$rows[$next]] === EditState::EDITED ? 'line-edited' : 'line-saved';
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

        for ($point = 0; $point < $points; $point++) {
            [$from, $to] = $layout->rowsOf($point);
            $strongest = [null, null];

            foreach ($comparison->runs()->runs($from, $to - $from) as [, , $left, $right, $result]) {
                if (! Comparison::isDifference($result, $ignoringUnimportant)) {
                    continue;
                }

                $isImportant = $result === LineResult::IMPORTANT;
                $isOrphan = is_null($left) || is_null($right);

                foreach ([$left, $right] as $side => $line) {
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
