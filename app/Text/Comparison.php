<?php

namespace App\Text;

use App\Text\Alignment\Block;
use App\Text\Alignment\BlockKind;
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
    private RowRuns $rows;

    private bool $isComplete = false;

    public function __construct(
        public readonly Document $left,
        public readonly Document $right,
        public readonly Settings $settings = new Settings,
    ) {
        $this->rows = new RowRuns;
    }

    public function __clone()
    {
        $this->rows = clone $this->rows;
    }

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
     * Two documents with the rows that were found for them already, by a worker that had the same two.
     */
    public static function fromRuns(Document $left, Document $right, Settings $settings, RowRuns $rows): self
    {
        $comparison = new self($left, $right, $settings);
        [$comparison->rows, $comparison->isComplete] = [$rows, true];

        return $comparison;
    }

    /**
     * Align the documents and compare each row, a block of rows at a time. After each block, and now and then within a long one, the
     * number of rows so far is handed over, so a caller can show them, and stops the work by not
     * asking for more.
     *
     * @return Generator<int, int>
     */
    public function build(): Generator
    {
        // Where both begin with the very same lines, every way of aligning pairs those.
        $shared = $this->left->sharedStart($this->right);

        yield from $this->take($this->settings->alignment->aligner()->align(Input::of($this->left, $this->right, $this->settings, $shared)), $shared);
    }

    /**
     * @param  iterable<Block>  $blocks
     * @param  int  $shared  How many of the first lines are the same on both sides, and not in the blocks.
     * @return Generator<int, int>
     */
    private function take(iterable $blocks, int $shared = 0): Generator
    {
        $this->rows = new RowRuns;
        $this->isComplete = false;

        $comparer = new LineComparer($this->settings);

        if ($shared > 0) {
            $this->rows->add(0, 0, LineResult::SAME, $shared);

            yield count($this->rows);
        }

        foreach ($blocks as $block) {
            $left = $block->kind === BlockKind::RIGHT_ONLY ? null : $block->left + $shared;
            $right = $block->kind === BlockKind::LEFT_ONLY ? null : $block->right + $shared;

            for ($offset = 0; $offset < $block->count; $offset++) {
                $leftLine = is_null($left) ? null : $left + $offset;
                $rightLine = is_null($right) ? null : $right + $offset;

                $this->rows->add($leftLine, $rightLine, $comparer->compare(
                    is_null($leftLine) ? null : $this->left->line($leftLine),
                    is_null($rightLine) ? null : $this->right->line($rightLine),
                ));

                if ($offset % 16_384 === 16_383 && $offset + 1 < $block->count) {
                    yield count($this->rows);
                }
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
        return $this->rows->row($index) ?? throw new OutOfRangeException('There is no row '.($index + 1).'.');
    }

    /**
     * A stretch of rows, or all of them.
     *
     * @return list<Row>
     */
    public function rows(int $from = 0, ?int $count = null): array
    {
        $rows = [];

        foreach ($this->rows->runs($from, $count) as [, $length, $left, $right, $result]) {
            for ($place = 0; $place < $length; $place++) {
                $rows[] = new Row(is_null($left) ? null : $left + $place, is_null($right) ? null : $right + $place, $result);
            }
        }

        return $rows;
    }

    /**
     * The rows as runs, to go over many of them at once.
     */
    public function runs(): RowRuns
    {
        return $this->rows;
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

        $this->rows->splice($from, $count, $rows);
    }

    /**
     * Give any number of rows another result at once. The rows keep their lines.
     *
     * @param  array<int, LineResult>  $results  By the number of the row, in rising order.
     */
    public function judge(array $results): void
    {
        $this->rows = $this->rows->judged($results);
    }

    /**
     * Add to the line numbers of every row from one down, after lines above them came or went.
     */
    public function shift(int $from, int $left, int $right): void
    {
        if ($left === 0 && $right === 0) {
            return;
        }

        $this->rows->shift($from, $left, $right);
    }

    /**
     * Add rows that a worker found meanwhile below those that are there.
     */
    public function grow(RowRuns $rows): void
    {
        $this->rows->addAll($rows);
    }

    /**
     * Have whoever takes this over from a worker keep both texts.
     */
    public function giveAway(): void
    {
        $this->left->giveAway();
        $this->right->giveAway();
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
        return $this->rows->rowOf($side, $line) ?? throw new OutOfRangeException("There is no row with line {$line}.");
    }

    /**
     * The first line of a side at a row or below it, or the number of lines when there is none.
     */
    public function lineFrom(Side $side, int $row): int
    {
        foreach ($this->rows->runs($row) as [, , $left, $right]) {
            if (! is_null($line = $side === Side::LEFT ? $left : $right)) {
                return $line;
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
        if (! self::isDifference($this->row($row)->result, $ignoringUnimportant)) {
            return null;
        }

        $from = $end = $row;

        foreach ($this->rows->runsAbove($row) as [$at, , , , $result]) {
            if (! self::isDifference($result, $ignoringUnimportant)) {
                break;
            }

            $from = $at;
        }

        foreach ($this->rows->runs($row) as [$at, $count, , , $result]) {
            if (! self::isDifference($result, $ignoringUnimportant)) {
                break;
            }

            $end = $at + $count - 1;
        }

        return new RowRange($from, $end - $from + 1);
    }

    /**
     * The next row below a row that is a difference, or the one above it for -1, or null when there is none.
     *
     * @param  bool  $ignoringUnimportant  As for `sections()`.
     */
    public function nextDifference(int $row, int $direction, bool $ignoringUnimportant = false): ?int
    {
        $runs = $direction > 0 ? $this->rows->runs(max(0, $row + 1)) : $this->rows->runsAbove($row - 1);

        foreach ($runs as [$at, $count, , , $result]) {
            if (self::isDifference($result, $ignoringUnimportant)) {
                return $direction > 0 ? $at : $at + $count - 1;
            }
        }

        return null;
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

        foreach ($this->rows->runs() as [, , , , $result]) {
            $differs = self::isDifference($result, $ignoringUnimportant);

            $sections += $differs && ! $inside ? 1 : 0;
            $inside = $differs;
        }

        return $sections;
    }

    /**
     * Whether a row with a result is a difference.
     */
    public static function isDifference(LineResult $result, bool $ignoringUnimportant): bool
    {
        return $result === LineResult::IMPORTANT
            || (! $ignoringUnimportant && ($result === LineResult::UNIMPORTANT || $result === LineResult::REPLACED));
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
        $end = is_null($count) ? count($this->rows) : $from + $count;
        $from = max(0, $from);
        $strongest = LineResult::SAME;

        foreach ($this->rows->runs($from, max(0, $end - $from)) as [, , $left, $right, $result]) {
            if (! is_null($side) && is_null($side === Side::LEFT ? $left : $right)) {
                continue;
            }

            if ($result === LineResult::IMPORTANT) {
                return LineResult::IMPORTANT;
            }

            if ($result === LineResult::UNIMPORTANT || $result === LineResult::REPLACED) {
                $strongest = LineResult::UNIMPORTANT;
            }
        }

        return $strongest;
    }
}
