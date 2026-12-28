<?php

namespace App\Text\Alignment;

use Generator;

/**
 * Patience alignment: after the walk from the top, the lines that occur exactly once on each side
 * of a region and match each other are its anchors, as many as keep their order on both sides, and
 * each region between two anchors is treated the same way.
 */
class Patience implements Aligner
{
    public function align(Input $input): Generator
    {
        $filler = new GapFiller($input, new Closeness($input));
        $windows = new Windows($input, $filler, $input->settings->skewTolerance);

        yield from FastPath::walk(
            $input,
            fn (int $left, int $leftEnd, int $right, int $rightEnd) => $this->region($input, $filler, $windows, [$left, $leftEnd, $right, $rightEnd]),
        );
    }

    /**
     * The blocks of a region. What is still to be done is kept as a list, a region or a finished
     * block in each place, and taken from its end.
     *
     * @param  array{int, int, int, int}  $region  The first line and the line after the last, left then right.
     * @return Generator<int, Block>
     */
    private function region(Input $input, GapFiller $filler, Windows $windows, array $region): Generator
    {
        $leftIds = $input->left->ids;
        $rightIds = $input->right->ids;
        $pending = [$region];

        while ($pending !== []) {
            $next = array_pop($pending);

            if ($next instanceof Block) {
                yield $next;

                continue;
            }

            [$left, $leftEnd, $right, $rightEnd] = $next;
            $start = 0;

            while ($left + $start < $leftEnd && $right + $start < $rightEnd && $leftIds[$left + $start] === $rightIds[$right + $start]) {
                $start++;
            }

            if ($start > 0) {
                yield Block::paired($left, $right, $start);

                $left += $start;
                $right += $start;
            }

            $end = 0;

            while ($leftEnd - $end > $left && $rightEnd - $end > $right && $leftIds[$leftEnd - $end - 1] === $rightIds[$rightEnd - $end - 1]) {
                $end++;
            }

            $leftEnd -= $end;
            $rightEnd -= $end;

            if ($end > 0) {
                $pending[] = Block::paired($leftEnd, $rightEnd, $end);
            }

            if ($left === $leftEnd || $right === $rightEnd) {
                yield from $filler->fill($left, $leftEnd, $right, $rightEnd);

                continue;
            }

            $anchors = $this->anchors($input, $left, $leftEnd, $right, $rightEnd);

            if ($anchors === []) {
                yield from $this->withoutAnchors($input, $filler, $windows, $left, $leftEnd, $right, $rightEnd);

                continue;
            }

            $pieces = [];

            foreach ($anchors as [$anchorLeft, $anchorRight]) {
                $pieces[] = [$left, $anchorLeft, $right, $anchorRight];
                $pieces[] = Block::paired($anchorLeft, $anchorRight, 1);
                $left = $anchorLeft + 1;
                $right = $anchorRight + 1;
            }

            $pieces[] = [$left, $leftEnd, $right, $rightEnd];

            array_push($pending, ...array_reverse($pieces));
        }
    }

    /**
     * The anchors of a region: of the lines that occur once on each side and match, the longest
     * sequence that rises on both sides.
     *
     * @return list<array{int, int}> A left line and its right line each.
     */
    private function anchors(Input $input, int $left, int $leftEnd, int $right, int $rightEnd): array
    {
        $leftIds = array_slice($input->left->ids, $left, $leftEnd - $left);
        $rightIds = array_slice($input->right->ids, $right, $rightEnd - $right);
        $leftTimes = array_count_values($leftIds);
        $rightTimes = array_count_values($rightIds);
        $places = [];

        foreach ($rightIds as $offset => $id) {
            if ($rightTimes[$id] === 1 && ($leftTimes[$id] ?? 0) === 1) {
                $places[$id] = $right + $offset;
            }
        }

        $matches = [];

        foreach ($leftIds as $offset => $id) {
            if (isset($places[$id])) {
                $matches[] = [$left + $offset, $places[$id]];
            }
        }

        return $this->longestRising($matches);
    }

    /**
     * The longest sequence of matches whose right lines rise, by patience sorting: each match goes
     * on the first pile whose top has a later right line, and remembers the top of the pile before.
     *
     * @param  list<array{int, int}>  $matches  In the order of their left lines.
     * @return list<array{int, int}>
     */
    private function longestRising(array $matches): array
    {
        $tops = $before = [];

        foreach ($matches as $match => [, $right]) {
            $low = 0;
            $high = count($tops);

            while ($low < $high) {
                $middle = intdiv($low + $high, 2);

                if ($matches[$tops[$middle]][1] < $right) {
                    $low = $middle + 1;
                } else {
                    $high = $middle;
                }
            }

            $before[$match] = $low > 0 ? $tops[$low - 1] : null;
            $tops[$low] = $match;
        }

        $sequence = [];

        for ($match = $tops === [] ? null : $tops[count($tops) - 1]; ! is_null($match); $match = $before[$match]) {
            $sequence[] = $matches[$match];
        }

        return array_reverse($sequence);
    }

    /**
     * The blocks of a region in which no line occurs exactly once on each side.
     *
     * @return iterable<Block>
     */
    private function withoutAnchors(Input $input, GapFiller $filler, Windows $windows, int $left, int $leftEnd, int $right, int $rightEnd): iterable
    {
        $rows = $leftEnd - $left;
        $columns = $rightEnd - $right;
        $repeated = array_sum(array_filter(
            array_count_values(array_slice($input->left->ids, $left, $rows)),
            fn (int $times) => $times > 1,
        ));
        $paired = min($rows, $columns);

        return match (PatienceFallback::for($input->settings, $repeated, max($rows, $columns), $input->tuning)) {
            PatienceFallback::BLOCKS => [
                Block::leftOnly($left, $right, $rows),
                Block::rightOnly($leftEnd, $right, $columns),
            ],
            PatienceFallback::BY_POSITION => array_values(array_filter([
                Block::paired($left, $right, $paired),
                $rows > $paired ? Block::leftOnly($left + $paired, $rightEnd, $rows - $paired) : null,
                $columns > $paired ? Block::rightOnly($leftEnd, $right + $paired, $columns - $paired) : null,
            ])),
            PatienceFallback::GAP_FILLER => $filler->fill($left, $leftEnd, $right, $rightEnd),
            PatienceFallback::WINDOWS => $windows->align($left, $leftEnd, $right, $rightEnd),
        };
    }
}
