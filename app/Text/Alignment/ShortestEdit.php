<?php

namespace App\Text\Alignment;

use LogicException;

/**
 * Myers' O(ND) difference algorithm in its linear-space form: the fewest removals and additions
 * that turn one sequence into another, found by meeting in the middle from both ends and doing the
 * same for each half.
 */
class ShortestEdit
{
    /**
     * The stretches both sequences keep, in order. Everything between two of them is removed from
     * the first sequence or added by the second.
     *
     * @param  list<int>  $first
     * @param  list<int>  $second
     * @return list<array{int, int, int}> Where a stretch starts in the first sequence, where in the
     *                                    second, and how long it is.
     */
    public static function kept(array $first, array $second): array
    {
        $kept = [];
        $pending = [[0, count($first), 0, count($second)]];

        while ($pending !== []) {
            [$low, $high, $otherLow, $otherHigh, $isKept] = [...array_pop($pending), false];

            if ($isKept) {
                self::keep($kept, $low, $otherLow, $high - $low);

                continue;
            }

            $start = 0;

            while ($low + $start < $high && $otherLow + $start < $otherHigh && $first[$low + $start] === $second[$otherLow + $start]) {
                $start++;
            }

            self::keep($kept, $low, $otherLow, $start);
            $low += $start;
            $otherLow += $start;
            $end = 0;

            while ($high - $end > $low && $otherHigh - $end > $otherLow && $first[$high - $end - 1] === $second[$otherHigh - $end - 1]) {
                $end++;
            }

            $high -= $end;
            $otherHigh -= $end;
            $pending[] = [$high, $high + $end, $otherHigh, $otherHigh + $end, true];

            if ($low === $high || $otherLow === $otherHigh) {
                continue;
            }

            [$from, $otherFrom, $to, $otherTo] = self::middle($first, $low, $high, $second, $otherLow, $otherHigh);

            $pending[] = [$to, $high, $otherTo, $otherHigh];
            $pending[] = [$from, $to, $otherFrom, $otherTo, true];
            $pending[] = [$low, $from, $otherLow, $otherFrom];
        }

        return $kept;
    }

    /**
     * Add a kept stretch to the list, joined to the one before when it carries straight on.
     *
     * @param  list<array{int, int, int}>  $kept
     */
    private static function keep(array &$kept, int $at, int $otherAt, int $length): void
    {
        if ($length === 0) {
            return;
        }

        $last = count($kept) - 1;

        if ($last >= 0 && $kept[$last][0] + $kept[$last][2] === $at && $kept[$last][1] + $kept[$last][2] === $otherAt) {
            $kept[$last][2] += $length;

            return;
        }

        $kept[] = [$at, $otherAt, $length];
    }

    /**
     * The kept stretch in the middle of a shortest edit of two stretches that differ at both
     * ends: where the paths that reach furthest from the top and from the bottom first meet.
     * The stretch may be empty.
     *
     * A path is only followed inside the two stretches: a step that would leave them is not taken.
     *
     * @return array{int, int, int, int} Its start in the first and in the second sequence, then its ends.
     */
    private static function middle(array $first, int $low, int $high, array $second, int $otherLow, int $otherHigh): array
    {
        $length = $high - $low;
        $otherLength = $otherHigh - $otherLow;
        $delta = $length - $otherLength;
        $odd = ($delta & 1) === 1;
        $most = intdiv($length + $otherLength + 1, 2);
        $zero = $most + 1;
        $down = array_fill(0, 2 * $most + 3, -1);
        $up = $down;

        for ($edits = 0; $edits <= $most; $edits++) {
            for ($diagonal = -$edits; $diagonal <= $edits; $diagonal += 2) {
                if ($edits === 0) {
                    $reach = 0;
                } else {
                    $across = $down[$zero + $diagonal - 1];
                    $across = $across >= 0 && $across < $length ? $across + 1 : -1;
                    $along = $down[$zero + $diagonal + 1];
                    $reach = $along >= 0 && $along - $diagonal <= $otherLength && $along > $across ? $along : $across;
                }

                if ($reach < 0) {
                    $down[$zero + $diagonal] = -1;

                    continue;
                }

                $from = $reach;
                $other = $reach - $diagonal;

                while ($reach < $length && $other < $otherLength && $first[$low + $reach] === $second[$otherLow + $other]) {
                    $reach++;
                    $other++;
                }

                $down[$zero + $diagonal] = $reach;
                $opposite = $delta - $diagonal;

                if ($odd && $opposite > -$edits && $opposite < $edits && $up[$zero + $opposite] >= 0 && $reach + $up[$zero + $opposite] >= $length) {
                    return [$low + $from, $otherLow + $from - $diagonal, $low + $reach, $otherLow + $other];
                }
            }

            for ($diagonal = -$edits; $diagonal <= $edits; $diagonal += 2) {
                if ($edits === 0) {
                    $reach = 0;
                } else {
                    $across = $up[$zero + $diagonal - 1];
                    $across = $across >= 0 && $across < $length ? $across + 1 : -1;
                    $along = $up[$zero + $diagonal + 1];
                    $reach = $along >= 0 && $along - $diagonal <= $otherLength && $along > $across ? $along : $across;
                }

                if ($reach < 0) {
                    $up[$zero + $diagonal] = -1;

                    continue;
                }

                $from = $reach;
                $other = $reach - $diagonal;

                while ($reach < $length && $other < $otherLength && $first[$high - $reach - 1] === $second[$otherHigh - $other - 1]) {
                    $reach++;
                    $other++;
                }

                $up[$zero + $diagonal] = $reach;
                $opposite = $delta - $diagonal;

                if (! $odd && $opposite >= -$edits && $opposite <= $edits && $down[$zero + $opposite] >= 0 && $reach + $down[$zero + $opposite] >= $length) {
                    return [$high - $reach, $otherHigh - $other, $high - $from, $otherHigh - $from + $diagonal];
                }
            }
        }

        throw new LogicException('Two sequences always have a shortest edit.');
    }
}
