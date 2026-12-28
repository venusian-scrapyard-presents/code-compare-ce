<?php

namespace App\Text\Alignment;

use Generator;

/**
 * Aligns a region window by window: finds the runs of matching lines in a window, chooses anchors
 * among them, and leaves what lies between the anchors to the gap filler.
 */
class Windows
{
    /** @var array<int, list<int>> The right lines with each key text, in order. */
    private array $places = [];

    /** The fewest lines a run needs to score as an anchor. */
    private readonly int $shortest;

    /**
     * @param  int  $skew  The most lines of each side in one window.
     */
    public function __construct(
        private readonly Input $input,
        private readonly GapFiller $filler,
        private readonly int $skew,
    ) {
        foreach ($input->right->ids as $line => $id) {
            $this->places[$id][] = $line;
        }

        $this->shortest = $input->left->heaviest > 0
            ? intdiv($input->tuning->anchorAbove, $input->left->heaviest) + 1
            : PHP_INT_MAX;
    }

    /**
     * The blocks of a region, given by the first line and the line after the last on each side.
     *
     * @return Generator<int, Block>
     */
    public function align(int $left, int $leftEnd, int $right, int $rightEnd): Generator
    {
        while ($left < $leftEnd && $right < $rightEnd) {
            $windowEnd = min($left + $this->skew, $leftEnd);
            $windowRightEnd = min($right + $this->skew, $rightEnd);
            $reachesEnd = $windowEnd === $leftEnd && $windowRightEnd === $rightEnd;

            [$runs, $goodEnough] = $this->search($left, $windowEnd, $right, $windowRightEnd);
            $runs = $this->shortened($runs, $windowEnd, $leftEnd, $windowRightEnd, $rightEnd);
            $anchors = is_null($goodEnough)
                ? AnchorChoice::choose($runs, $this->input->left, $this->input->tuning)
                : $this->upTo($this->extended($goodEnough, $leftEnd, $rightEnd), $runs);

            if ($anchors === []) {
                yield from $this->filler->fill($left, $windowEnd, $right, $windowRightEnd);

                $left = $windowEnd;
                $right = $windowRightEnd;

                continue;
            }

            foreach ($anchors as $anchor) {
                yield from $this->filler->fill($left, $anchor->left, $right, $anchor->right);
                yield Block::paired($anchor->left, $anchor->right, $anchor->length);

                $left = $anchor->leftEnd();
                $right = $anchor->rightEnd();
            }

            if (is_null($goodEnough) && $reachesEnd) {
                yield from $this->filler->fill($left, $leftEnd, $right, $rightEnd);

                return;
            }
        }

        yield from $this->remainder($left, $leftEnd, $right, $rightEnd);
    }

    /**
     * The lines of the one side that has any left, in blocks of a limited size.
     *
     * @return Generator<int, Block>
     */
    private function remainder(int $left, int $leftEnd, int $right, int $rightEnd): Generator
    {
        $most = $this->input->tuning->orphanBlock;

        for (; $left < $leftEnd; $left += $most) {
            yield Block::leftOnly($left, $right, min($most, $leftEnd - $left));
        }

        for (; $right < $rightEnd; $right += $most) {
            yield Block::rightOnly($left, $right, min($most, $rightEnd - $right));
        }
    }

    /**
     * The candidate anchors of a window in the order a search outward from its top corner meets
     * them: by how far a run starts from the corner, both sides added, and among equals by the
     * earlier start on the right. The search ends at the first run that is good enough, which is
     * given apart from the ones met before it.
     *
     * Left lines are looked up at a spacing of the fewest lines a candidate can have, since a run
     * that long takes in one of them wherever it starts. Looking up ends early once a run that is
     * good enough starts nearer the corner than any run the lines not yet looked up could hold.
     *
     * @return array{list<Run>, Run|null}
     */
    private function search(int $left, int $leftEnd, int $right, int $rightEnd): array
    {
        $step = $this->shortest;

        if ($step > $leftEnd - $left || $step > $rightEnd - $right) {
            return [[], null];
        }

        $leftIds = $this->input->left->ids;
        $rightIds = $this->input->right->ids;
        $above = $this->input->tuning->anchorAbove;
        $enough = $this->input->tuning->goodEnough;
        $runs = [];
        $goodEnough = null;

        for ($row = $left + $step - 1; $row < $leftEnd; $row += $step) {
            $places = $this->places[$leftIds[$row]] ?? [];

            for ($place = $this->firstFrom($places, $right); $place < count($places) && $places[$place] < $rightEnd; $place++) {
                $column = $places[$place];
                $back = 0;

                while ($back < $step && $row - $back > $left && $column - $back > $right
                    && $leftIds[$row - $back - 1] === $rightIds[$column - $back - 1]) {
                    $back++;
                }

                if ($back === $step) {
                    continue;
                }

                $length = $back + 1;

                while ($row - $back + $length < $leftEnd && $column - $back + $length < $rightEnd
                    && $leftIds[$row - $back + $length] === $rightIds[$column - $back + $length]) {
                    $length++;
                }

                $run = Run::of($row - $back, $column - $back, $length, $this->input->left);

                if ($run->score > $above) {
                    $runs[] = $run;
                }

                if ($run->score >= $enough && (is_null($goodEnough) || $this->isMetBefore($run, $goodEnough))) {
                    $goodEnough = $run;
                }
            }

            if (! is_null($goodEnough) && $goodEnough->left - $left + $goodEnough->right - $right < $row - $step + 2 - $left) {
                break;
            }
        }

        $before = is_null($goodEnough)
            ? $runs
            : array_filter($runs, fn (Run $run) => $this->isMetBefore($run, $goodEnough));

        usort($before, fn (Run $one, Run $other) => [$one->left + $one->right, $one->right] <=> [$other->left + $other->right, $other->right]);

        return [$before, $goodEnough];
    }

    /**
     * Whether a search outward from the top corner of a window meets one run before another.
     */
    private function isMetBefore(Run $run, Run $other): bool
    {
        return [$run->left + $run->right, $run->right] < [$other->left + $other->right, $other->right];
    }

    /**
     * Where in an ascending list the entries that are not below a value start.
     *
     * @param  list<int>  $values
     */
    private function firstFrom(array $values, int $value): int
    {
        $low = 0;
        $high = count($values);

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if ($values[$middle] < $value) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low;
    }

    /**
     * A run carried on past the window for as long as its lines match.
     */
    private function extended(Run $run, int $leftEnd, int $rightEnd): Run
    {
        $leftIds = $this->input->left->ids;
        $rightIds = $this->input->right->ids;
        $length = $run->length;

        while ($run->left + $length < $leftEnd && $run->right + $length < $rightEnd
            && $leftIds[$run->left + $length] === $rightIds[$run->right + $length]) {
            $length++;
        }

        return Run::of($run->left, $run->right, $length, $this->input->left);
    }

    /**
     * The runs with those shortened that touch the far edge of a window while both sides go on
     * beyond it. Such a run gives up its last pair, so that the next window starts on that pair and
     * sees how the run goes on. It stays a candidate with the score of what it keeps.
     *
     * @param  list<Run>  $runs
     * @return list<Run>
     */
    private function shortened(array $runs, int $windowEnd, int $leftEnd, int $windowRightEnd, int $rightEnd): array
    {
        $kept = [];

        foreach ($runs as $run) {
            $touches = $run->leftEnd() === $windowEnd || $run->rightEnd() === $windowRightEnd;

            if ($touches && $run->leftEnd() < $leftEnd && $run->rightEnd() < $rightEnd) {
                $run = Run::of($run->left, $run->right, $run->length - 1, $this->input->left);
            }

            if ($run->length > 0) {
                $kept[] = $run;
            }
        }

        return $kept;
    }

    /**
     * The anchors of a window whose search ended at a run that is good enough: that run, and the
     * anchors chosen among the runs met before it that lie before it.
     *
     * @param  list<Run>  $runs
     * @return list<Run>
     */
    private function upTo(Run $goodEnough, array $runs): array
    {
        $clear = AnchorChoice::clearOf($goodEnough, $runs, $this->input->left, $this->input->tuning);
        $before = array_filter($clear, fn (Run $run) => $run->left < $goodEnough->left);

        return [...AnchorChoice::choose(array_values($before), $this->input->left, $this->input->tuning), $goodEnough];
    }
}
