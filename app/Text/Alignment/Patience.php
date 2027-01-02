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
        $input->left->reach($region[1]);
        $input->right->reach($region[3]);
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

            Lines::requireRoom(700 * count($anchors));
            $pieces = [];

            foreach ($anchors as [$anchorLeft, $anchorRight, $length]) {
                $pieces[] = [$left, $anchorLeft, $right, $anchorRight];
                $pieces[] = Block::paired($anchorLeft, $anchorRight, $length);
                $left = $anchorLeft + $length;
                $right = $anchorRight + $length;
            }

            $pieces[] = [$left, $leftEnd, $right, $rightEnd];

            array_push($pending, ...array_reverse($pieces));
        }
    }

    /**
     * The anchors of a region: of the lines that occur once on each side and match, the longest
     * sequence that rises on both sides.
     *
     * In a long file nearly every line can be one, so what is known of each is a number and not a list.
     *
     * @return list<array{int, int, int}> A left line, its right line, and how many lines go on from there as anchors.
     */
    private function anchors(Input $input, int $left, int $leftEnd, int $right, int $rightEnd): array
    {
        // Every line takes about this many bytes here at the most.
        Lines::requireRoom(200 * max($leftEnd - $left, $rightEnd - $right));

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

        unset($leftTimes, $rightTimes, $rightIds);
        $lefts = $rights = [];

        foreach ($leftIds as $offset => $id) {
            if (isset($places[$id])) {
                $lefts[] = $left + $offset;
                $rights[] = $places[$id];
            }
        }

        unset($leftIds, $places);
        $anchors = [];
        $last = -1;

        foreach ($this->longestRising($rights) as $match) {
            if ($last >= 0 && $lefts[$match] === $anchors[$last][0] + $anchors[$last][2] && $rights[$match] === $anchors[$last][1] + $anchors[$last][2]) {
                $anchors[$last][2]++;
            } else {
                $anchors[++$last] = [$lefts[$match], $rights[$match], 1];

                if ($last % 65_536 === 65_535) {
                    Lines::requireRoom();
                }
            }
        }

        return $anchors;
    }

    /**
     * The longest sequence of matches whose right lines rise, by patience sorting: each match goes
     * on the first pile whose top has a later right line, and remembers the top of the pile before.
     *
     * @param  list<int>  $rights  The right line of each match, in the order of their left lines.
     * @return list<int> Which matches they are.
     */
    private function longestRising(array $rights): array
    {
        $tops = $before = [];

        foreach ($rights as $match => $right) {
            $low = 0;
            $high = count($tops);

            while ($low < $high) {
                $middle = intdiv($low + $high, 2);

                if ($rights[$tops[$middle]] < $right) {
                    $low = $middle + 1;
                } else {
                    $high = $middle;
                }
            }

            $before[] = $low > 0 ? $tops[$low - 1] : -1;
            $tops[$low] = $match;
        }

        $sequence = [];

        for ($match = $tops === [] ? -1 : $tops[count($tops) - 1]; $match >= 0; $match = $before[$match]) {
            $sequence[] = $match;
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
