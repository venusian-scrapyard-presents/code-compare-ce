<?php

namespace App\Text;

use Countable;

/**
 * The rows of a comparison, held as runs: rows one after another whose lines follow on each other and that have the
 * same result are one run, however many they are. Most files of any length come to few of them.
 */
class RowRuns implements Countable
{
    /** @var list<int> The first row of each run. */
    private array $at = [];

    /** @var list<int> Its left line, or -1 where the left side has gaps. */
    private array $left = [];

    /** @var list<int> */
    private array $right = [];

    /** @var list<LineResult> */
    private array $results = [];

    private int $count = 0;

    /** The run that was found last. */
    private int $near = 0;

    public function count(): int
    {
        return $this->count;
    }

    /**
     * Add rows at the end.
     *
     * @param  int|null  $left  The left line of the first of them, or null where the left side has gaps.
     */
    public function add(?int $left, ?int $right, LineResult $result, int $count = 1): void
    {
        $last = count($this->at) - 1;

        if ($last >= 0 && $this->results[$last] === $result) {
            $length = $this->count - $this->at[$last];

            if (($this->left[$last] < 0 ? null : $this->left[$last] + $length) === $left
                && ($this->right[$last] < 0 ? null : $this->right[$last] + $length) === $right) {
                $this->count += $count;

                return;
            }
        }

        $this->at[] = $this->count;
        $this->left[] = $left ?? -1;
        $this->right[] = $right ?? -1;
        $this->results[] = $result;
        $this->count += $count;
    }

    /**
     * Add all the rows of another.
     */
    public function addAll(self $others): void
    {
        foreach ($others->runs() as [, $count, $left, $right, $result]) {
            $this->add($left, $right, $result, $count);
        }
    }

    /**
     * The rows from one on, as rows of their own.
     */
    public function from(int $row): self
    {
        $rest = new self;

        foreach ($this->runs($row) as [, $count, $left, $right, $result]) {
            $rest->add($left, $right, $result, $count);
        }

        return $rest;
    }

    /**
     * The row with a number, or null when there is none.
     */
    public function row(int $number): ?Row
    {
        if ($number < 0 || $number >= $this->count) {
            return null;
        }

        $run = $this->runOf($number);
        $place = $number - $this->at[$run];

        return new Row(
            $this->left[$run] < 0 ? null : $this->left[$run] + $place,
            $this->right[$run] < 0 ? null : $this->right[$run] + $place,
            $this->results[$run],
        );
    }

    /**
     * The runs a stretch of rows is made of: the first row of each, how many rows it has in the stretch, its lines on
     * both sides, null for gaps, and the result.
     *
     * @return iterable<array{int, int, int|null, int|null, LineResult}>
     */
    public function runs(int $from = 0, ?int $count = null): iterable
    {
        $end = is_null($count) ? $this->count : min($this->count, $from + $count);
        $from = max(0, $from);

        for ($run = $from < $end ? $this->runOf($from) : 0; $from < $end; $run++) {
            $place = $from - $this->at[$run];
            $next = min($end, $this->at[$run + 1] ?? $this->count);

            yield [
                $from,
                $next - $from,
                $this->left[$run] < 0 ? null : $this->left[$run] + $place,
                $this->right[$run] < 0 ? null : $this->right[$run] + $place,
                $this->results[$run],
            ];

            $from = $next;
        }
    }

    /**
     * The same from a row upwards: the last row of each run comes first, with the lines of its first row.
     *
     * @return iterable<array{int, int, int|null, int|null, LineResult}>
     */
    public function runsAbove(int $row): iterable
    {
        for ($run = $row >= 0 ? $this->runOf(min($row, $this->count - 1)) : -1; $run >= 0; $run--) {
            yield [
                $this->at[$run],
                min($row + 1, $this->at[$run + 1] ?? $this->count) - $this->at[$run],
                $this->left[$run] < 0 ? null : $this->left[$run],
                $this->right[$run] < 0 ? null : $this->right[$run],
                $this->results[$run],
            ];
        }
    }

    /**
     * Put rows in the place of a stretch of rows. The lines of the rows below stay the ones they were.
     *
     * @param  list<Row>  $rows
     */
    public function splice(int $from, int $count, array $rows): void
    {
        $start = $this->cut($from);
        $end = $this->cut($from + $count);
        $put = new self;

        foreach ($rows as $row) {
            $put->add($row->left, $row->right, $row->result);
        }

        array_splice($this->at, $start, $end - $start, array_map(fn (int $at) => $at + $from, $put->at));
        array_splice($this->left, $start, $end - $start, $put->left);
        array_splice($this->right, $start, $end - $start, $put->right);
        array_splice($this->results, $start, $end - $start, $put->results);

        $grown = count($rows) - $count;

        for ($run = $start + count($put->at), $runs = count($this->at); $grown !== 0 && $run < $runs; $run++) {
            $this->at[$run] += $grown;
        }

        $this->count += $grown;
        $this->near = 0;
        $this->join($start + count($put->at));
        $this->join($start);
    }

    /**
     * The same rows, some of them with another result. However many those are, the runs are gone over once.
     *
     * @param  array<int, LineResult>  $results  By the number of the row, in rising order.
     */
    public function judged(array $results): self
    {
        $judged = new self;
        $rows = array_keys($results);
        $next = 0;

        foreach ($this->runs() as [$from, $count, $left, $right, $result]) {
            $add = fn (int $row, LineResult $as, int $many) => $judged->add(
                is_null($left) ? null : $left + $row - $from, is_null($right) ? null : $right + $row - $from, $as, $many,
            );
            [$done, $end] = [$from, $from + $count];

            while (($row = $rows[$next] ?? PHP_INT_MAX) < $end) {
                $next++;

                if ($row > $done) {
                    $add($done, $result, $row - $done);
                }

                $add($row, $results[$row], 1);
                $done = $row + 1;
            }

            if ($done < $end) {
                $add($done, $result, $end - $done);
            }
        }

        return $judged;
    }

    /**
     * Add to the line numbers of every row from one down.
     */
    public function shift(int $from, int $left, int $right): void
    {
        for ($run = $this->cut($from), $runs = count($this->at); $run < $runs; $run++) {
            if ($this->left[$run] >= 0) {
                $this->left[$run] += $left;
            }

            if ($this->right[$run] >= 0) {
                $this->right[$run] += $right;
            }
        }

        $this->near = 0;
    }

    /**
     * The row a line of a side stands on, or null when there is none.
     */
    public function rowOf(Side $side, int $line): ?int
    {
        $lines = $side === Side::LEFT ? $this->left : $this->right;
        [$low, $high] = [0, count($lines) - 1];

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);

            for ($run = $middle; $run <= $high && $lines[$run] < 0; $run++);

            if ($run > $high || $lines[$run] > $line) {
                $high = $middle - 1;
            } elseif ($line < $lines[$run] + ($this->at[$run + 1] ?? $this->count) - $this->at[$run]) {
                return $this->at[$run] + $line - $lines[$run];
            } else {
                $low = $run + 1;
            }
        }

        return null;
    }

    /**
     * Have a run begin at a row, and say which it is. At the end that is one past the last.
     */
    private function cut(int $row): int
    {
        if ($row >= $this->count) {
            return count($this->at);
        }

        $run = $this->runOf($row);
        $place = $row - $this->at[$run];

        if ($place === 0) {
            return $run;
        }

        array_splice($this->at, $run + 1, 0, [$row]);
        array_splice($this->left, $run + 1, 0, [$this->left[$run] < 0 ? -1 : $this->left[$run] + $place]);
        array_splice($this->right, $run + 1, 0, [$this->right[$run] < 0 ? -1 : $this->right[$run] + $place]);
        array_splice($this->results, $run + 1, 0, [$this->results[$run]]);

        return $run + 1;
    }

    /**
     * Make a run one with that above it when they go on from each other.
     */
    private function join(int $run): void
    {
        if ($run <= 0 || $run >= count($this->at) || $this->results[$run] !== $this->results[$run - 1]) {
            return;
        }

        $length = $this->at[$run] - $this->at[$run - 1];

        foreach ([$this->left, $this->right] as $lines) {
            if ($lines[$run] !== ($lines[$run - 1] < 0 ? -1 : $lines[$run - 1] + $length)) {
                return;
            }
        }

        array_splice($this->at, $run, 1);
        array_splice($this->left, $run, 1);
        array_splice($this->right, $run, 1);
        array_splice($this->results, $run, 1);
    }

    private function runOf(int $row): int
    {
        if (($this->at[$this->near] ?? PHP_INT_MAX) <= $row && $row < ($this->at[$this->near + 1] ?? PHP_INT_MAX)) {
            return $this->near;
        }

        [$low, $high] = [0, count($this->at) - 1];

        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            $this->at[$middle] <= $row ? $low = $middle : $high = $middle - 1;
        }

        return $this->near = $low;
    }

    /**
     * Numbers as bytes: a worker hands them over at once that way, and not one by one.
     */
    public function __serialize(): array
    {
        $packed = fn (array $numbers) => implode('', array_map(fn (array $some) => pack('q*', ...$some), array_chunk($numbers, 8_192)));
        $names = array_map(fn (LineResult $result) => $result->name, LineResult::cases());
        $places = array_flip($names);

        return [
            $packed($this->at), $packed($this->left), $packed($this->right),
            implode('', array_map(fn (LineResult $result) => (string) $places[$result->name], $this->results)),
            $this->count,
        ];
    }

    public function __unserialize(array $data): void
    {
        $unpacked = fn (string $bytes) => $bytes === '' ? [] : array_values(unpack('q*', $bytes));
        $cases = LineResult::cases();

        [$this->at, $this->left, $this->right] = array_map($unpacked, array_slice($data, 0, 3));
        $this->results = $data[3] === '' ? [] : array_map(fn (string $place) => $cases[(int) $place], str_split($data[3]));
        $this->count = $data[4];
    }
}
