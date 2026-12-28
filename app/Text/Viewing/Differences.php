<?php

namespace App\Text\Viewing;

use App\Text\Comparison;
use App\Text\Difference;
use App\Text\Inline;
use App\Text\Line;
use App\Text\LineResult;
use App\Text\Row;
use App\Text\RowRange;
use App\Text\Side;

/**
 * The differences of a comparison as they are shown and moved between: its sections, and what is marked
 * inside its rows. The marks of a row are worked out when they are asked for, and kept.
 *
 * The time that takes grows with the square of how much of two lines differs, so in a row that differs
 * over a long stretch only its beginning is looked into, and the rest of the stretch is marked whole.
 */
class Differences
{
    /** @var array<string, Marks> */
    private array $known = [];

    /**
     * @param  bool  $ignoringUnimportant  Whether unimportant differences count as none.
     * @param  int  $most  How many bytes of a differing stretch are looked into.
     * @param  int  $limit  The most bytes of a line that are looked at.
     * @param  int  $keep  How many rows' marks are kept before starting over.
     */
    public function __construct(
        private readonly Comparison $comparison,
        public readonly bool $ignoringUnimportant = false,
        private readonly int $most = 500,
        private readonly int $limit = 4_096,
        private readonly int $keep = 1_000,
    ) {}

    /**
     * What a row counts as.
     */
    public function result(int $row): LineResult
    {
        $result = $this->comparison->row($row)->result;

        return match (true) {
            $result === LineResult::IMPORTANT => $result,
            $result === LineResult::SAME, $result === LineResult::UNKNOWN, $this->ignoringUnimportant => LineResult::SAME,
            default => LineResult::UNIMPORTANT,
        };
    }

    public function isDifference(int $row): bool
    {
        return $this->result($row) !== LineResult::SAME;
    }

    /**
     * The section a row is in, or null when it is no difference.
     */
    public function sectionAt(int $row): ?RowRange
    {
        return $this->comparison->sectionAt($row, $this->ignoringUnimportant);
    }

    /**
     * The next section below a row, or the one above it for -1, among the rows that are shown. The
     * section the row is in is left. Null when there is none.
     */
    public function nextSection(int $row, int $direction, VisibleRows $rows): ?RowRange
    {
        $list = $rows->rows();
        $here = $row >= 0 && $row < count($this->comparison) ? $this->sectionAt($row) : null;
        $from = match (true) {
            is_null($here) => $row,
            $direction > 0 => $here->from + $here->count - 1,
            default => $here->from,
        };

        for ($at = $this->placeIn($list, $from, $direction); isset($list[$at]); $at += $direction) {
            if ($this->isDifference($list[$at])) {
                return $this->sectionAt($list[$at]);
            }
        }

        return null;
    }

    /**
     * The next piece of text that differs after a place on a side, or the one before it for -1, among
     * the rows that are shown: its row and its position. Where the side has a gap the position is 0.
     *
     * @return array{int, int}|null
     */
    public function nextPiece(Side $side, int $row, int $offset, int $direction, VisibleRows $rows): ?array
    {
        if ($rows->has($row) && $this->isDifference($row)) {
            $pieces = $this->marks($row)->pieces($side);
            $here = $direction > 0
                ? array_find($pieces, fn (int $piece) => $piece > $offset)
                : array_last(array_filter($pieces, fn (int $piece) => $piece < $offset));

            if (! is_null($here)) {
                return [$row, $here];
            }
        }

        $list = $rows->rows();

        for ($at = $this->placeIn($list, $row, $direction); isset($list[$at]); $at += $direction) {
            if ($this->isDifference($list[$at])) {
                $pieces = $this->marks($list[$at])->pieces($side) ?: [0];

                return [$list[$at], $direction > 0 ? $pieces[0] : array_last($pieces)];
            }
        }

        return null;
    }

    /**
     * What is marked in a row.
     */
    public function marks(int $row): Marks
    {
        [$left, $right] = $this->lines($this->comparison->row($row));
        $key = $this->key($left, $right);

        if (! isset($this->known[$key])) {
            if (count($this->known) >= $this->keep) {
                $this->known = [];
            }

            $this->known[$key] = $this->isDifference($row) ? $this->compare($row, $left, $right) : Marks::from([]);
        }

        return $this->known[$key];
    }

    /**
     * What is marked in a row if that has been worked out, or is no work.
     */
    public function knownMarks(int $row): ?Marks
    {
        return $this->isDifference($row)
            ? $this->known[$this->key(...$this->lines($this->comparison->row($row)))] ?? null
            : Marks::from([]);
    }

    /**
     * How many sections have an important difference, and how many have only unimportant ones.
     *
     * @return array{int, int}
     */
    public function count(): array
    {
        $counts = [0, 0];
        $strongest = LineResult::SAME;

        foreach ($this->comparison->rows() as $row) {
            $result = $this->ignoringUnimportant && $row->result !== LineResult::IMPORTANT ? LineResult::SAME : $row->result;

            if ($result === LineResult::SAME || $result === LineResult::UNKNOWN) {
                $counts = $this->counted($counts, $strongest);
                $strongest = LineResult::SAME;
            } elseif ($strongest !== LineResult::IMPORTANT) {
                $strongest = $result;
            }
        }

        return $this->counted($counts, $strongest);
    }

    /**
     * @param  array{int, int}  $counts
     * @return array{int, int}
     */
    private function counted(array $counts, LineResult $section): array
    {
        return match ($section) {
            LineResult::SAME => $counts,
            LineResult::IMPORTANT => [$counts[0] + 1, $counts[1]],
            default => [$counts[0], $counts[1] + 1],
        };
    }

    /**
     * Where to go on in a list of rows from a row that may not be in it.
     *
     * @param  list<int>  $list
     */
    private function placeIn(array $list, int $row, int $direction): int
    {
        [$low, $high] = [0, count($list)];

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            ($direction > 0 ? $list[$middle] <= $row : $list[$middle] < $row) ? $low = $middle + 1 : $high = $middle;
        }

        return $direction > 0 ? $low : $low - 1;
    }

    private function compare(int $row, ?Line $left, ?Line $right): Marks
    {
        $settings = $this->comparison->settings;

        if (is_null($left) || is_null($right)) {
            return Marks::from(new Inline($settings, $this->limit)->segments($left, $right), $this->ignoringUnimportant);
        }

        [$before, $after] = $this->shared($left->text, $right->text);
        $differs = max(strlen($left->text), strlen($right->text)) - $before - $after;

        if ($differs <= $this->most) {
            return Marks::from(new Inline($settings, $this->limit)->segments($left, $right), $this->ignoringUnimportant);
        }

        $limit = min($this->limit, $before + $this->most);
        $rest = array_map(function (Line $line) use ($limit, $before, $after): array {
            $end = strlen(mb_strcut($line->text, 0, strlen($line->text) - $after, 'UTF-8'));

            return [min($end, max(strlen($line->start($limit)), strlen(mb_strcut($line->text, 0, $before, 'UTF-8')))), $end];
        }, [$left, $right]);

        return Marks::from(
            new Inline($settings, $limit)->segments($left, $right),
            $this->ignoringUnimportant,
            $rest,
            $this->result($row) === LineResult::IMPORTANT ? Difference::IMPORTANT : Difference::UNIMPORTANT,
        );
    }

    /**
     * How many bytes two texts share at their start, and then at their end.
     *
     * @return array{int, int}
     */
    private function shared(string $one, string $other): array
    {
        $before = strspn($one ^ $other, "\0");
        $most = min(strlen($one), strlen($other)) - $before;
        $after = $most > 0 ? strspn(strrev(substr($one, -$most)) ^ strrev(substr($other, -$most)), "\0") : 0;

        return [$before, $after];
    }

    /**
     * @return array{?Line, ?Line}
     */
    private function lines(Row $row): array
    {
        return [
            is_null($row->left) ? null : $this->comparison->left->line($row->left),
            is_null($row->right) ? null : $this->comparison->right->line($row->right),
        ];
    }

    private function key(?Line $left, ?Line $right): string
    {
        return is_null($left) ? "right\n{$right->text}" : (is_null($right) ? "left\n{$left->text}" : "{$left->ending->name}{$right->ending->name}\n{$left->text}\n{$right->text}");
    }
}
