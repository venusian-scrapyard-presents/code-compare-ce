<?php

namespace App\Text\Alignment;

use App\Text\LineWeight;
use Generator;

/**
 * Aligns a region window by window: finds the runs of matching lines in a window, chooses anchors
 * among them, and leaves what lies between the anchors to the gap filler.
 */
class Windows
{
    /** @var array<int, list<int>> The right lines with each key text, in order, among those near the window. */
    private array $places = [];

    /** From which right line on they are in there, and up to which. */
    private int $placedFrom = 0;

    private int $placedTo = 0;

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
        $this->shortest = intdiv($input->tuning->anchorAbove, LineWeight::IMPORTANT->value) + 1;
    }

    /**
     * The blocks of a region, given by the first line and the line after the last on each side.
     *
     * @param  bool  $mayStop  As for the walk, which never goes on after windows.
     * @return Generator<int, Block, mixed, array{int, int, bool}|null>
     */
    public function align(int $left, int $leftEnd, int $right, int $rightEnd, bool $mayStop = false): Generator
    {
        $stopAt = $left + $right + 2 * $this->input->tuning->linesAtATime;

        while ($left < $leftEnd && $right < $rightEnd) {
            if ($mayStop && $left + $right >= $stopAt) {
                return [$left, $right, false];
            }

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

                return null;
            }
        }

        yield from $this->remainder($left, $leftEnd, $right, $rightEnd);

        return null;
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

        $this->place($right, $rightEnd);
        $this->input->left->reach($leftEnd);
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
     * Have the right lines of a window looked up by their key text. Windows only go down, so lines far above are
     * let go of.
     */
    private function place(int $from, int $to): void
    {
        $this->input->right->reach($to);

        if ($from < $this->placedFrom || $from > $this->placedTo || $from > $this->placedFrom + 64 * $this->skew) {
            [$this->places, $this->placedFrom, $this->placedTo] = [[], $from, $from];
        }

        for ($ids = $this->input->right->ids; $this->placedTo < $to; $this->placedTo++) {
            $this->places[$ids[$this->placedTo]][] = $this->placedTo;
        }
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
        $length = $run->length;
        $leftIds = $rightIds = [];

        while ($run->left + $length < $leftEnd && $run->right + $length < $rightEnd) {
            if (! isset($leftIds[$run->left + $length], $rightIds[$run->right + $length])) {
                $leftIds = $rightIds = [];
                $this->input->left->reach($run->left + $length + 4_096);
                $this->input->right->reach($run->right + $length + 4_096);
                [$leftIds, $rightIds] = [$this->input->left->ids, $this->input->right->ids];
            }

            if ($leftIds[$run->left + $length] !== $rightIds[$run->right + $length]) {
                break;
            }

            $length++;
        }

        unset($leftIds, $rightIds);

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
