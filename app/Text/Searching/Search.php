<?php

namespace App\Text\Searching;

use App\Text\Comparison;
use App\Text\Side;
use App\Text\Viewing\VisibleRows;
use Generator;

/**
 * Goes through the lines of a comparison that are shown, in the order of a side, and then those of the other side.
 *
 * However long the texts are, it does a little at a time: each of its generators yields between two parts of the
 * work, so that whoever runs it can do something else meanwhile, and returns what it found. The comparison must not
 * change until then.
 */
class Search
{
    /** @var array<string, list<array{int, int}>> The stretches of lines that are shown, each with the first and the one after the last, by the side's name. */
    private array $shown = [];

    /** How much was looked at since it last yielded, in bytes. */
    private int $done = 0;

    /**
     * @param  non-empty-list<Side>  $sides  In their order.
     * @param  int  $part  About how many bytes are looked at between two yields. A line counts as 64 more.
     */
    public function __construct(
        private readonly Comparison $comparison,
        private readonly VisibleRows $rows,
        private readonly Pattern $pattern,
        private readonly array $sides,
        private readonly int $part = 1_048_576,
    ) {}

    /**
     * The next match from a place, or the one before it for -1. A match that is at the place already is found
     * again only after all others.
     *
     * @param  int  $offset  Where in the line of the row it begins. A row without one counts as its start.
     * @return Generator<int, null, null, Hit|null>
     */
    public function next(Side $side, int $row, int $offset, int $direction, bool $wraps): Generator
    {
        if (! in_array($side, $this->sides, true)) {
            [$side, $offset] = [$this->sides[0], 0];
        }

        $line = $this->comparison->lineFrom($side, $row);
        $offset = $this->comparison->row($row)->has($side) ? $offset : 0;
        $sides = $direction > 0 ? $this->sides : array_reverse($this->sides);
        $place = array_search($side, $sides, true);

        foreach ([false, ...($wraps ? [true] : [])] as $hasWrapped) {
            foreach ($hasWrapped ? array_slice($sides, 0, $place + 1) : array_slice($sides, $place) as $one) {
                $isSame = $one === $side;
                [$from, $to] = match (true) {
                    ! $isSame => [0, PHP_INT_MAX],
                    $hasWrapped === $direction > 0 => [0, $line + 1],
                    default => [$line, PHP_INT_MAX],
                };
                $hit = yield from $this->through($one, $from, $to, $direction, $isSame && ! $hasWrapped ? $line : null, $offset);

                if (! is_null($hit)) {
                    return new Hit($one, ...$hit, hasWrapped: $hasWrapped);
                }
            }
        }

        return null;
    }

    /**
     * Every line with a match, and how many matches there are in all.
     *
     * @return Generator<int, null, null, array{array<string, list<int>>, int}> The lines by the side's name.
     */
    public function all(): Generator
    {
        $lines = [];
        $count = 0;

        foreach ($this->sides as $side) {
            $lines[$side->name] = [];

            foreach ($this->shownOn($side) as [$from, $to]) {
                foreach ($this->comparison->document($side)->texts($from, $to - $from) as $text) {
                    if (($matches = $this->pattern->countIn($text)) > 0) {
                        $lines[$side->name][] = $from;
                        $count += $matches;
                    }

                    $from++;

                    if ($this->isDue($text)) {
                        yield;
                    }
                }
            }
        }

        return [$lines, $count];
    }

    /**
     * @param  int|null  $begin  The line that is looked at only from the offset on, or up to it when going up.
     * @return Generator<int, null, null, array{int, int, int}|null> The line, and where the match starts and ends.
     */
    private function through(Side $side, int $from, int $to, int $direction, ?int $begin, int $offset): Generator
    {
        $document = $this->comparison->document($side);
        $shown = $this->shownOn($side);

        foreach ($direction > 0 ? $shown : array_reverse($shown) as [$first, $end]) {
            [$first, $end] = [max($first, $from), min($end, $to)];

            while ($first < $end) {
                $count = min(1_024, $end - $first);
                $start = $direction > 0 ? $first : $end - $count;
                $texts = iterator_to_array($document->texts($start, $count), false);

                foreach ($direction > 0 ? $texts : array_reverse($texts, true) as $place => $text) {
                    $line = $start + $place;
                    $match = $direction > 0
                        ? $this->pattern->first($text, $line === $begin ? min($offset, strlen($text)) : 0)
                        : $this->pattern->last($text, $line === $begin ? $offset : PHP_INT_MAX);

                    if (! is_null($match)) {
                        return [$line, ...$match];
                    }

                    if ($this->isDue($text)) {
                        yield;
                    }
                }

                [$first, $end] = $direction > 0 ? [$first + $count, $end] : [$first, $start];
            }
        }

        return null;
    }

    private function isDue(string $text): bool
    {
        $this->done += strlen($text) + 64;

        if ($this->done < $this->part) {
            return false;
        }

        $this->done = 0;

        return true;
    }

    /**
     * @return list<array{int, int}>
     */
    private function shownOn(Side $side): array
    {
        return $this->shown[$side->name] ??= array_values(array_filter(array_map(
            fn (array $rows) => [$this->comparison->lineFrom($side, $rows[0]), $this->comparison->lineFrom($side, $rows[0] + $rows[1])],
            $this->rows->stretches(),
        ), fn (array $lines) => $lines[0] < $lines[1]));
    }
}
