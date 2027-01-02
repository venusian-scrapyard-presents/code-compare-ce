<?php

namespace App\Text\Viewing;

use App\Text\Comparison;
use Countable;

/**
 * The rows of a comparison a display filter shows, and a bar wherever it hides some. Both sides show the
 * same ones. Heights are counted in the height of a row.
 */
readonly class VisibleRows implements Countable
{
    /**
     * @param  list<VisibleStretch>  $stretches  From the top down.
     */
    private function __construct(private array $stretches, private float $barHeight = 0.0) {}

    /**
     * Every row, with nothing hidden.
     */
    public static function all(int $count): self
    {
        return new self($count > 0 ? [new VisibleStretch(0, $count, 0.0, 0)] : []);
    }

    /**
     * The rows that are differences, the rows that are the same, or neither.
     *
     * @param  bool  $ignoringUnimportant  Whether a row with only an unimportant difference counts as the same.
     * @param  int  $context  How many of the hidden rows on each side of a shown one are shown with it.
     * @param  float  $barHeight  How high a bar is.
     * @param  list<int>  $opened  The first row of each bar whose rows are shown all the same.
     */
    public static function of(
        Comparison $comparison,
        bool $differences,
        bool $same,
        bool $ignoringUnimportant = false,
        int $context = 0,
        float $barHeight = 0.5,
        array $opened = [],
    ): self {
        if ($differences && $same) {
            return self::all(count($comparison));
        }

        $runs = self::runs($comparison, $differences, $same, $ignoringUnimportant);
        $runs = $context > 0 ? self::withContext($runs, $context) : $runs;
        $stretches = [];
        $top = 0.0;
        $before = 0;

        foreach ($runs as [$from, $count, $isShown]) {
            $isOpen = ! $isShown && in_array($from, $opened, true);

            if (! $isShown) {
                $stretches[] = new VisibleStretch($from, $count, $top, $before, isBar: true, isOpen: $isOpen);
                $top += $barHeight;
            }

            if ($isShown || $isOpen) {
                $stretches[] = new VisibleStretch($from, $count, $top, $before);
                $top += $count;
                $before += $count;
            }
        }

        return new self($stretches, $barHeight);
    }

    /**
     * How many rows are shown.
     */
    public function count(): int
    {
        $last = array_last($this->stretches);

        return is_null($last) ? 0 : $last->before + ($last->isBar ? 0 : $last->count);
    }

    /**
     * How high the list is, bars included.
     */
    public function height(): float
    {
        $last = array_last($this->stretches);

        return is_null($last) ? 0.0 : $last->top + ($last->isBar ? $this->barHeight : $last->count);
    }

    /**
     * How far down a row is, or null when it is hidden.
     */
    public function topOf(int $row): ?float
    {
        $stretch = $this->stretchOf($row);

        return is_null($stretch) ? null : $stretch->top + $row - $stretch->from;
    }

    public function has(int $row): bool
    {
        return ! is_null($this->stretchOf($row));
    }

    /**
     * What is at a height, or null above the list and below it.
     */
    public function at(float $height): ?RowPlace
    {
        return $height < 0.0 || $height >= $this->height() ? null : $this->placeIn($this->stretchAt($height), $height);
    }

    /**
     * What is between two heights, in part included.
     *
     * @return list<RowPlace>
     */
    public function between(float $from, float $to): array
    {
        $from = max(0.0, $from);
        $to = min($to, $this->height());
        $places = [];

        if ($from >= $to) {
            return [];
        }

        for ($index = $this->stretchAt($from); isset($this->stretches[$index]) && $this->stretches[$index]->top < $to; $index++) {
            $stretch = $this->stretches[$index];

            if ($stretch->isBar) {
                $places[] = $this->placeIn($index, $stretch->top);

                continue;
            }

            $first = max(0, (int) floor($from - $stretch->top));
            $end = min($stretch->count, (int) ceil($to - $stretch->top));

            for ($offset = $first; $offset < $end; $offset++) {
                $places[] = new RowPlace($stretch->from + $offset, $stretch->top + $offset);
            }
        }

        return $places;
    }

    /**
     * The row at a height, or the nearest that is shown. Null when none is.
     */
    public function rowNear(float $height): ?int
    {
        $height = min(max(0.0, $height), max(0.0, $this->height() - 1e-6));
        $place = $this->at($height);

        return match (true) {
            is_null($place) => null,
            is_null($place->bar) => $place->row,
            default => $this->nearest($place->row),
        };
    }

    /**
     * The row itself when it is shown, else the nearest shown row above it, else the nearest below.
     */
    public function nearest(int $row): ?int
    {
        if ($this->count() === 0) {
            return null;
        }

        if ($this->has($row)) {
            return $row;
        }

        $before = $this->shownBefore($row);

        return $this->rowAt(max(0, $before - 1));
    }

    /**
     * The shown row a number of rows further down, or up when it is negative. It ends at the first and
     * the last.
     */
    public function step(int $row, int $by): ?int
    {
        $from = $this->nearest($row);

        return is_null($from) ? null : $this->rowAt(min($this->count() - 1, max(0, $this->shownBefore($from) + $by)));
    }

    /**
     * The shown rows from one row to another, both included.
     *
     * @return list<int>
     */
    public function rows(int $from = 0, int $to = PHP_INT_MAX): array
    {
        $rows = [];

        foreach ($this->stretches as $stretch) {
            $first = max($from, $stretch->from);
            $last = min($to, $stretch->from + $stretch->count - 1);

            if (! $stretch->isBar && $first <= $last) {
                $rows = $rows === [] ? range($first, $last) : [...$rows, ...range($first, $last)];
            }
        }

        return $rows;
    }

    /**
     * The stretches of rows that are shown, each with its first row and how many it has.
     *
     * @return list<array{int, int}>
     */
    public function stretches(): array
    {
        return array_map(
            fn (VisibleStretch $stretch) => [$stretch->from, $stretch->count],
            array_values(array_filter($this->stretches, fn (VisibleStretch $stretch) => ! $stretch->isBar)),
        );
    }

    /**
     * Whether no row is hidden.
     */
    public function hasAll(): bool
    {
        return array_all($this->stretches, fn (VisibleStretch $stretch) => ! $stretch->isBar);
    }

    /**
     * The next row that is shown below a row, or above it for -1. Null when there is none.
     */
    public function next(int $row, int $direction): ?int
    {
        $shown = $this->shownBefore($direction > 0 ? $row + 1 : $row) - ($direction > 0 ? 0 : 1);

        return $shown < 0 || $shown >= $this->count() ? null : $this->rowAt($shown);
    }

    /**
     * The bar that hides a row, or that stands above it while it is open.
     */
    public function barOf(int $row): ?VisibleStretch
    {
        return array_find(
            $this->stretches,
            fn (VisibleStretch $stretch) => $stretch->isBar && $row >= $stretch->from && $row < $stretch->from + $stretch->count,
        );
    }

    /**
     * Neighbouring rows that are shown alike, each with the first, how many, and whether they are shown.
     *
     * @return list<array{int, int, bool}>
     */
    private static function runs(Comparison $comparison, bool $differences, bool $same, bool $ignoringUnimportant): array
    {
        $runs = [];
        $from = 0;
        $was = null;

        foreach ($comparison->runs()->runs() as [$index, , , , $result]) {
            $isShown = Comparison::isDifference($result, $ignoringUnimportant) ? $differences : $same;

            if ($isShown !== $was) {
                if (! is_null($was)) {
                    $runs[] = [$from, $index - $from, $was];
                }

                [$from, $was] = [$index, $isShown];
            }
        }

        return is_null($was) ? [] : [...$runs, [$from, count($comparison) - $from, $was]];
    }

    /**
     * @param  list<array{int, int, bool}>  $runs
     * @return list<array{int, int, bool}>
     */
    private static function withContext(array $runs, int $context): array
    {
        $result = [];
        $last = count($runs) - 1;

        foreach ($runs as $index => [$from, $count, $isShown]) {
            $above = ! $isShown && $index > 0 ? min($context, $count) : 0;
            $below = ! $isShown && $index < $last ? min($context, $count - $above) : 0;

            foreach ($isShown ? [[$from, $count, true]] : [
                [$from, $above, true],
                [$from + $above, $count - $above - $below, false],
                [$from + $count - $below, $below, true],
            ] as [$start, $length, $shows]) {
                $before = array_key_last($result);

                if ($length > 0 && ! is_null($before) && $result[$before][2] && $shows) {
                    $result[$before][1] += $length;
                } elseif ($length > 0) {
                    $result[] = [$start, $length, $shows];
                }
            }
        }

        return $result;
    }

    private function placeIn(int $index, float $height): RowPlace
    {
        $stretch = $this->stretches[$index];

        if ($stretch->isBar) {
            return new RowPlace($stretch->from, $stretch->top, $stretch);
        }

        $offset = min($stretch->count - 1, (int) floor($height - $stretch->top));

        return new RowPlace($stretch->from + $offset, $stretch->top + $offset);
    }

    /**
     * The number of the stretch at a height in the list.
     */
    private function stretchAt(float $height): int
    {
        return $this->last(fn (VisibleStretch $stretch) => $stretch->top <= $height) ?? 0;
    }

    /**
     * The stretch that shows a row, or null when it is hidden.
     */
    private function stretchOf(int $row): ?VisibleStretch
    {
        // An open bar and the rows under it begin at the same row, and the rows come second.
        $index = $this->last(fn (VisibleStretch $stretch) => $stretch->from <= $row);
        $stretch = is_null($index) ? null : $this->stretches[$index];

        return is_null($stretch) || $stretch->isBar || $row >= $stretch->from + $stretch->count ? null : $stretch;
    }

    /**
     * How many shown rows are above a row, shown or not.
     */
    private function shownBefore(int $row): int
    {
        $index = $this->last(fn (VisibleStretch $stretch) => $stretch->from <= $row);

        if (is_null($index)) {
            return 0;
        }

        $stretch = $this->stretches[$index];

        return $stretch->before + ($stretch->isBar ? 0 : min($row - $stretch->from, $stretch->count));
    }

    /**
     * The shown row with a number of shown rows above it, of which there is one.
     */
    private function rowAt(int $before): int
    {
        // A bar with as many rows above it is followed by the rows it separates, so this is never a bar.
        $stretch = $this->stretches[$this->last(fn (VisibleStretch $stretch) => $stretch->before <= $before)];

        return $stretch->from + $before - $stretch->before;
    }

    /**
     * The number of the last stretch a test holds for. It holds for every one before that too.
     *
     * @param  callable(VisibleStretch): bool  $holds
     */
    private function last(callable $holds): ?int
    {
        [$low, $high] = [0, count($this->stretches)];

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            $holds($this->stretches[$middle]) ? $low = $middle + 1 : $high = $middle;
        }

        return $low === 0 ? null : $low - 1;
    }
}
