<?php

namespace App\Text;

use App\Text\Alignment\Block;
use App\Text\Alignment\Input;
use Countable;
use Generator;
use OutOfRangeException;

/**
 * Two documents as the rows both sides share, under one settings object. Rows are counted from 0.
 *
 * A row keeps what comparing its lines found, not how that is shown, so unimportant differences
 * can be counted or ignored without comparing again.
 */
class Comparison implements Countable
{
    /** @var list<Row> */
    private array $rows = [];

    private bool $isComplete = false;

    public function __construct(
        public readonly Document $left,
        public readonly Document $right,
        public readonly Settings $settings = new Settings,
    ) {}

    /**
     * Align and compare two documents to the end.
     */
    public static function of(Document $left, Document $right, Settings $settings = new Settings): self
    {
        $comparison = new self($left, $right, $settings);

        iterator_count($comparison->build());

        return $comparison;
    }

    /**
     * Compare two documents by an alignment that was already found, for instance in a worker.
     *
     * @param  iterable<Block>  $blocks  The whole alignment of the two documents.
     */
    public static function fromBlocks(Document $left, Document $right, Settings $settings, iterable $blocks): self
    {
        $comparison = new self($left, $right, $settings);

        iterator_count($comparison->take($blocks));

        return $comparison;
    }

    /**
     * Align the documents and compare each row, a block of rows at a time. After each block the
     * number of rows so far is handed over, so a caller can show them, and stops the work by not
     * asking for more.
     *
     * @return Generator<int, int>
     */
    public function build(): Generator
    {
        yield from $this->take($this->settings->alignment->aligner()->align(Input::of($this->left, $this->right, $this->settings)));
    }

    /**
     * @param  iterable<Block>  $blocks
     * @return Generator<int, int>
     */
    private function take(iterable $blocks): Generator
    {
        $this->rows = [];
        $this->isComplete = false;

        $comparer = new LineComparer($this->settings);
        $left = $this->left->lines();
        $right = $this->right->lines();

        foreach ($blocks as $block) {
            foreach ($block->rows() as [$leftLine, $rightLine]) {
                $this->rows[] = new Row($leftLine, $rightLine, $comparer->compare(
                    is_null($leftLine) ? null : $left[$leftLine],
                    is_null($rightLine) ? null : $right[$rightLine],
                ));
            }

            yield count($this->rows);
        }

        $this->isComplete = true;
    }

    /**
     * Whether every line of both documents has its row.
     */
    public function isComplete(): bool
    {
        return $this->isComplete;
    }

    public function count(): int
    {
        return count($this->rows);
    }

    public function row(int $index): Row
    {
        return $this->rows[$index] ?? throw new OutOfRangeException('There is no row '.($index + 1).'.');
    }

    /**
     * A stretch of rows, or all of them.
     *
     * @return list<Row>
     */
    public function rows(int $from = 0, ?int $count = null): array
    {
        return array_slice($this->rows, $from, $count);
    }

    /**
     * Put other rows in the place of a stretch of rows. The new rows may be more or fewer.
     *
     * @param  list<Row>  $rows
     */
    public function replace(int $from, int $count, array $rows): void
    {
        if ($from < 0 || $count < 0 || $from + $count > count($this->rows)) {
            throw new OutOfRangeException('There are no rows '.($from + 1).' to '.($from + $count).'.');
        }

        array_splice($this->rows, $from, $count, $rows);
    }

    /**
     * Add to the line numbers of every row from one down, after lines above them came or went.
     */
    public function shift(int $from, int $left, int $right): void
    {
        if ($left === 0 && $right === 0) {
            return;
        }

        for ($index = $from, $end = count($this->rows); $index < $end; $index++) {
            $row = $this->rows[$index];

            $this->rows[$index] = new Row(
                is_null($row->left) ? null : $row->left + $left,
                is_null($row->right) ? null : $row->right + $right,
                $row->result,
            );
        }
    }

    public function document(Side $side): Document
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }

    /**
     * The row a line stands on.
     */
    public function rowOf(Side $side, int $line): int
    {
        $low = 0;
        $high = count($this->rows) - 1;

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            $row = $middle;

            while ($row <= $high && ! $this->rows[$row]->has($side)) {
                $row++;
            }

            $found = $row <= $high ? $this->rows[$row]->line($side) : null;

            if ($found === $line) {
                return $row;
            }

            if (is_null($found) || $found > $line) {
                $high = $middle - 1;
            } else {
                $low = $row + 1;
            }
        }

        throw new OutOfRangeException("There is no row with line {$line}.");
    }

    /**
     * The first line of a side at a row or below it, or the number of lines when there is none.
     */
    public function lineFrom(Side $side, int $row): int
    {
        for ($end = count($this->rows); $row < $end; $row++) {
            if ($this->rows[$row]->has($side)) {
                return $this->rows[$row]->line($side);
            }
        }

        return count($this->document($side));
    }

    /**
     * The difference section a row stands in, or null when the row is no difference.
     *
     * @param  bool  $ignoringUnimportant  As for `sections()`.
     */
    public function sectionAt(int $row, bool $ignoringUnimportant = false): ?RowRange
    {
        if (! $this->differs($this->row($row), $ignoringUnimportant)) {
            return null;
        }

        $from = $end = $row;

        while ($from > 0 && $this->differs($this->rows[$from - 1], $ignoringUnimportant)) {
            $from--;
        }

        while ($end + 1 < count($this->rows) && $this->differs($this->rows[$end + 1], $ignoringUnimportant)) {
            $end++;
        }

        return new RowRange($from, $end - $from + 1);
    }

    /**
     * How many difference sections there are: runs of consecutive rows that are differences.
     *
     * @param  bool  $ignoringUnimportant  Whether a row with only an unimportant difference counts
     *                                     as no difference, and so ends a section.
     */
    public function sections(bool $ignoringUnimportant = false): int
    {
        $sections = 0;
        $inside = false;

        foreach ($this->rows as $row) {
            $differs = $this->differs($row, $ignoringUnimportant);

            $sections += $differs && ! $inside ? 1 : 0;
            $inside = $differs;
        }

        return $sections;
    }

    private function differs(Row $row, bool $ignoringUnimportant): bool
    {
        return $row->result === LineResult::IMPORTANT
            || (! $ignoringUnimportant && ($row->result === LineResult::UNIMPORTANT || $row->result === LineResult::REPLACED));
    }

    /**
     * What the comparison found as a whole.
     */
    public function result(): ComparisonResult
    {
        return match ($this->strongest()) {
            LineResult::IMPORTANT => ComparisonResult::IMPORTANT_DIFFERENCES,
            LineResult::UNIMPORTANT => ComparisonResult::UNIMPORTANT_DIFFERENCES,
            default => ComparisonResult::SAME,
        };
    }

    /**
     * The strongest result among a stretch of rows: important, then unimportant, then same.
     *
     * @param  Side|null  $side  Only rows with a line on this side are looked at.
     */
    public function strongest(int $from = 0, ?int $count = null, ?Side $side = null): LineResult
    {
        $end = min(count($this->rows), is_null($count) ? count($this->rows) : $from + $count);
        $strongest = LineResult::SAME;

        for ($index = max(0, $from); $index < $end; $index++) {
            $row = $this->rows[$index];

            if (! is_null($side) && ! $row->has($side)) {
                continue;
            }

            if ($row->result === LineResult::IMPORTANT) {
                return LineResult::IMPORTANT;
            }

            if ($row->result === LineResult::UNIMPORTANT || $row->result === LineResult::REPLACED) {
                $strongest = LineResult::UNIMPORTANT;
            }
        }

        return $strongest;
    }
}
