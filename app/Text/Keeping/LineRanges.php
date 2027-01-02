<?php

namespace App\Text\Keeping;

use App\Text\Line;

/**
 * The lines of a text as it is now: ranges of lines as they were read, which stay in their blocks, and ranges of
 * lines that were put in, which are held here. A text that was just read is one range.
 *
 * An edit changes the ranges it touches and moves those below. It never goes over the lines of the text.
 */
class LineRanges
{
    /** @var list<int> The number of the first line of each range. */
    private array $at = [0];

    /** @var list<int|null> Which line as read a range begins with, or null for one of lines that were put in. */
    private array $first = [0];

    /** @var list<list<Line>|null> The lines that were put in, or null for a range as read. */
    private array $lines = [null];

    private int $count;

    /** The range that was found last. */
    private int $near = 0;

    public function __construct(
        private readonly LineBlocks $blocks,
    ) {
        $this->count = $blocks->count;
    }

    public function count(): int
    {
        return $this->count;
    }

    /**
     * The line with a number, or null when there is none.
     */
    public function line(int $number): ?Line
    {
        if ($number < 0 || $number >= $this->count) {
            return null;
        }

        $range = $this->rangeOf($number);
        $place = $number - $this->at[$range];

        return is_null($this->first[$range]) ? $this->lines[$range][$place] : $this->blocks->line($this->first[$range] + $place);
    }

    /**
     * @return list<Line>
     */
    public function slice(int $from, int $count): array
    {
        $lines = [];

        foreach ($this->parts($from, $count) as [$range, $place, $length]) {
            if (is_null($this->first[$range])) {
                $lines = [...$lines, ...array_slice($this->lines[$range], $place, $length)];

                continue;
            }

            for ($number = $this->first[$range] + $place, $end = $number + $length; $number < $end; $number++) {
                $lines[] = $this->blocks->line($number);
            }
        }

        return $lines;
    }

    /**
     * Put lines in the place of a stretch of lines.
     *
     * @param  list<Line>  $lines
     */
    public function splice(int $from, int $count, array $lines): void
    {
        // Typing in a line that was put in before changes that line alone.
        if ($count === count($lines) && $count > 0 && is_null($this->first[$range = $this->rangeOf($from)])
            && $from - $this->at[$range] + $count <= count($this->lines[$range])) {
            array_splice($this->lines[$range], $from - $this->at[$range], $count, $lines);

            return;
        }

        $start = $this->cut($from);
        $end = $this->cut($from + $count);
        $grown = count($lines) - $count;
        $replaced = $end - $start;

        // What is put in beside lines that were put in joins them.
        if ($lines !== [] && $start > 0 && is_null($this->first[$start - 1])) {
            $start--;
            $replaced++;
            $from = $this->at[$start];
            $lines = [...$this->lines[$start], ...$lines];
        }

        if ($lines !== [] && $end < count($this->at) && is_null($this->first[$end])) {
            $lines = [...$lines, ...$this->lines[$end]];
            $replaced++;
        }

        array_splice($this->at, $start, $replaced, $lines === [] ? [] : [$from]);
        array_splice($this->first, $start, $replaced, $lines === [] ? [] : [null]);
        array_splice($this->lines, $start, $replaced, $lines === [] ? [] : [$lines]);

        for ($range = $start + ($lines === [] ? 0 : 1), $ranges = count($this->at); $range < $ranges; $range++) {
            $this->at[$range] += $grown;
        }

        $this->count += $grown;
        $this->near = 0;
    }

    /**
     * Put lines in the place of others, one for one, wherever they are. However many there are, the ranges are gone
     * over once.
     *
     * @param  array<int, Line>  $lines  By their number, in rising order.
     */
    public function put(array $lines): void
    {
        [$at, $first, $put] = [[], [], []];
        $add = function (int $number, ?int $read, ?array $lines) use (&$at, &$first, &$put): void {
            $last = count($at) - 1;

            if (! is_null($lines) && $last >= 0 && ! is_null($put[$last])) {
                array_push($put[$last], ...$lines);

                return;
            }

            [$at[], $first[], $put[]] = [$number, $read, $lines];
        };

        $numbers = array_keys($lines);
        $next = 0;

        foreach ($this->at as $range => $from) {
            $end = $this->at[$range + 1] ?? $this->count;
            $there = $this->lines[$range];
            $done = $from;

            while (($number = $numbers[$next] ?? PHP_INT_MAX) < $end) {
                $next++;

                if (! is_null($there)) {
                    $there[$number - $from] = $lines[$number];

                    continue;
                }

                if ($number > $done) {
                    $add($done, $this->first[$range] + $done - $from, null);
                }

                $add($number, null, [$lines[$number]]);
                $done = $number + 1;
            }

            if (! is_null($there)) {
                $add($from, null, $there);
            } elseif ($done < $end) {
                $add($done, $this->first[$range] + $done - $from, null);
            }
        }

        [$this->at, $this->first, $this->lines, $this->near] = [$at, $first, $put, 0];
    }

    /**
     * The lines that were put in, by their number.
     *
     * @return iterable<int, Line>
     */
    public function putIn(): iterable
    {
        foreach ($this->lines as $range => $lines) {
            foreach ($lines ?? [] as $place => $line) {
                yield $this->at[$range] + $place => $line;
            }
        }
    }

    /**
     * The text of the lines with their endings, a piece at a time.
     *
     * @return iterable<string>
     */
    public function pieces(): iterable
    {
        foreach ($this->parts(0, $this->count) as [$range, $place, $length]) {
            if (! is_null($this->first[$range])) {
                yield from $this->blocks->pieces($this->first[$range] + $place, $length);

                continue;
            }

            foreach (array_chunk($this->lines[$range], 1_024) as $lines) {
                yield implode('', array_map(fn (Line $line) => $line->text.$line->ending->value, $lines));
            }
        }
    }

    /**
     * The text of each line of a stretch without its ending, in order.
     *
     * @return iterable<string>
     */
    public function texts(int $from, int $count): iterable
    {
        foreach ($this->parts($from, $count) as [$range, $place, $length]) {
            if (! is_null($this->first[$range])) {
                yield from $this->blocks->textsOf($this->first[$range] + $place, $length);

                continue;
            }

            for ($end = $place + $length; $place < $end; $place++) {
                yield $this->lines[$range][$place]->text;
            }
        }
    }

    /**
     * How many of the first lines are the very same in another text, as far as both are as they were read.
     */
    public function sharedStart(self $other): int
    {
        return $this->first[0] !== 0 || $other->first[0] !== 0 ? 0 : min(
            $this->blocks->sharedStart($other->blocks),
            $this->at[1] ?? PHP_INT_MAX,
            $other->at[1] ?? PHP_INT_MAX,
        );
    }

    /**
     * Have a range begin at a line, and say which it is. At the end that is one past the last.
     */
    private function cut(int $number): int
    {
        if ($number === $this->count) {
            return count($this->at);
        }

        $range = $this->rangeOf($number);
        $place = $number - $this->at[$range];

        if ($place === 0) {
            return $range;
        }

        $isPutIn = is_null($this->first[$range]);
        array_splice($this->at, $range + 1, 0, [$number]);
        array_splice($this->first, $range + 1, 0, [$isPutIn ? null : $this->first[$range] + $place]);
        array_splice($this->lines, $range + 1, 0, [$isPutIn ? array_slice($this->lines[$range], $place) : null]);

        if ($isPutIn) {
            $this->lines[$range] = array_slice($this->lines[$range], 0, $place);
        }

        return $range + 1;
    }

    /**
     * The parts of the ranges that a stretch of lines is made of: the range, the place in it and how many.
     *
     * @return iterable<array{int, int, int}>
     */
    private function parts(int $from, int $count): iterable
    {
        $end = min($this->count, $from + $count);

        for ($range = $from < $end ? $this->rangeOf($from) : 0; $from < $end; $range++) {
            $next = min($end, $this->at[$range + 1] ?? $this->count);

            yield [$range, $from - $this->at[$range], $next - $from];

            $from = $next;
        }
    }

    private function rangeOf(int $number): int
    {
        if ($this->at[$this->near] <= $number && $number < ($this->at[$this->near + 1] ?? PHP_INT_MAX)) {
            return $this->near;
        }

        [$low, $high] = [0, count($this->at) - 1];

        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            $this->at[$middle] <= $number ? $low = $middle : $high = $middle - 1;
        }

        return $this->near = $low;
    }
}
