<?php

namespace App\Text\Editing;

use App\Text\Comparison;
use App\Text\Line;
use App\Text\LineComparer;
use App\Text\LineEnding;
use App\Text\Row;
use App\Text\Side;

/**
 * A stretch of rows being edited, as pairs of lines, and the change it comes to. An edit says which
 * line stands where; what follows from that is worked out here: rows left without a line go, a line
 * has an ending exactly when it is not the last of its file, no two endings run together, a file
 * keeps at least one line, and every row that changed is compared again.
 *
 * Nothing in the comparison changes until the change is applied.
 */
class Draft
{
    /** @var array<int, array{Line|null, Line|null}> The lines of each row, left and right, by row number. */
    private array $pairs;

    /** @var array<int, list<array{Line|null, Line|null}>> New rows, by the row they stand before. */
    private array $added = [];

    /**
     * @param  int  $from  The first row of the stretch.
     * @param  int  $count  How many rows it has. None is a place between two rows.
     */
    public function __construct(
        private readonly Comparison $comparison,
        private readonly int $from,
        private readonly int $count,
    ) {
        $this->pairs = $count > 0
            ? array_combine(range($from, $from + $count - 1), $this->pairsAsTheyAre($from, $count))
            : [];
    }

    /**
     * Put a line on a side of a row, or a gap.
     */
    public function put(int $row, Side $side, ?Line $line): void
    {
        $this->pairs[$row][$side === Side::LEFT ? 0 : 1] = $line;
    }

    /**
     * Put new rows before a row, with these lines on one side and a gap on the other. The row can
     * be the one after the stretch.
     *
     * @param  list<Line>  $lines
     */
    public function add(int $row, Side $side, array $lines): void
    {
        $this->added[$row] = array_map(fn (Line $line) => $side === Side::LEFT ? [$line, null] : [null, $line], $lines);
    }

    /**
     * Put the lines of the stretch into other rows.
     *
     * @param  list<array{Line|null, Line|null}>  $pairs
     */
    public function arrange(array $pairs): void
    {
        $this->pairs = [];
        $this->added = [$this->from => $pairs];
    }

    /**
     * What the edit comes to, or null when it changes nothing.
     */
    public function change(): ?Change
    {
        $from = $this->from;
        $end = $from + $this->count;
        $pairs = $this->pairsInOrder();

        foreach (Side::cases() as $side) {
            [$pairs, $from] = $this->reachLineAbove($pairs, $from, $end, $side);
        }

        foreach (Side::cases() as $side) {
            $pairs = $this->withEndings($pairs, $end, $side);
        }

        foreach (Side::cases() as $side) {
            [$pairs, $from, $end] = $this->settle($pairs, $from, $end, $side);
        }

        $before = $this->pairsAsTheyAre($from, $end - $from);
        $most = min(count($before), count($pairs));
        $top = $bottom = 0;

        while ($top < $most && $before[$top] === $pairs[$top]) {
            $top++;
        }

        while ($bottom < $most - $top && $before[count($before) - 1 - $bottom] === $pairs[count($pairs) - 1 - $bottom]) {
            $bottom++;
        }

        $before = array_slice($before, $top, count($before) - $top - $bottom);
        $pairs = array_slice($pairs, $top, count($pairs) - $top - $bottom);

        return $before === [] && $pairs === [] ? null : $this->changeOf($from + $top, $before, $pairs);
    }

    /**
     * @param  list<array{Line|null, Line|null}>  $before
     * @param  list<array{Line|null, Line|null}>  $after
     */
    private function changeOf(int $row, array $before, array $after): Change
    {
        $comparer = new LineComparer($this->comparison->settings);
        $left = $nextLeft = $this->comparison->lineFrom(Side::LEFT, $row);
        $right = $nextRight = $this->comparison->lineFrom(Side::RIGHT, $row);

        return new Change(
            $row,
            $this->comparison->rows($row, count($before)),
            array_map(function (array $pair) use ($comparer, &$nextLeft, &$nextRight) {
                return new Row(
                    is_null($pair[0]) ? null : $nextLeft++,
                    is_null($pair[1]) ? null : $nextRight++,
                    $comparer->compare(...$pair),
                );
            }, $after),
            $this->lineChange($left, $before, $after, Side::LEFT),
            $this->lineChange($right, $before, $after, Side::RIGHT),
        );
    }

    /**
     * @param  list<array{Line|null, Line|null}>  $before
     * @param  list<array{Line|null, Line|null}>  $after
     */
    private function lineChange(int $first, array $before, array $after, Side $side): LineChange
    {
        $before = $this->linesOf($before, $side);
        $after = $this->linesOf($after, $side);

        return $before === $after ? new LineChange($first, [], []) : new LineChange($first, $before, $after);
    }

    /**
     * The pairs of the stretch from top to bottom, without rows that have no line left.
     *
     * @return list<array{Line|null, Line|null}>
     */
    private function pairsInOrder(): array
    {
        $pairs = [];

        for ($row = $this->from; $row <= $this->from + $this->count; $row++) {
            array_push($pairs, ...$this->added[$row] ?? []);

            if (isset($this->pairs[$row])) {
                $pairs[] = $this->pairs[$row];
            }
        }

        return array_values(array_filter($pairs, fn (array $pair) => ! is_null($pair[0]) || ! is_null($pair[1])));
    }

    /**
     * Take the line above the stretch in when it gains or loses its ending, because it becomes the
     * last line of its file or stops being it. A side with no line left gets an empty one.
     *
     * @param  list<array{Line|null, Line|null}>  $pairs
     * @return array{list<array{Line|null, Line|null}>, int} The pairs, and the row they start at.
     */
    private function reachLineAbove(array $pairs, int $from, int $end, Side $side): array
    {
        $document = $this->comparison->document($side);
        $first = $this->comparison->lineFrom($side, $from);
        $hadLines = $first < count($document);
        $hasLines = $this->linesOf($pairs, $side) !== [];

        if (! $this->reachesEnd($end, $side) || $hadLines === $hasLines) {
            return [$pairs, $from];
        }

        if ($first === 0) {
            return [$this->withEmptyLine($pairs, $side), $from];
        }

        $above = $this->comparison->rowOf($side, $first - 1);

        return [[...$this->pairsAsTheyAre($above, $from - $above), ...$pairs], $above];
    }

    /**
     * An empty file is one empty line. It takes the last row of the stretch.
     *
     * @param  list<array{Line|null, Line|null}>  $pairs
     * @return non-empty-list<array{Line|null, Line|null}>
     */
    private function withEmptyLine(array $pairs, Side $side): array
    {
        $document = $this->comparison->document($side);
        $last = $document->line(count($document) - 1);
        $pairs = $pairs === [] ? [[null, null]] : $pairs;

        $pairs[array_key_last($pairs)][$side === Side::LEFT ? 0 : 1] = $last->text === '' ? $last : new Line('');

        return $pairs;
    }

    /**
     * Give every line an ending but the last of its file. An empty file takes the style of the other, so
     * that a file copied to where there is none comes out the same.
     *
     * @param  list<array{Line|null, Line|null}>  $pairs
     * @return list<array{Line|null, Line|null}>
     */
    private function withEndings(array $pairs, int $end, Side $side): array
    {
        $place = $side === Side::LEFT ? 0 : 1;
        $document = $this->comparison->document($side);
        $isEmpty = count($document) === 1 && $document->line(0)->text === '';
        $style = $document->endingStyle()
            ?? ($isEmpty ? $this->comparison->document($side->other())->endingStyle() : null)
            ?? LineEnding::UNIX;
        $isLast = $this->reachesEnd($end, $side);

        for ($index = count($pairs) - 1; $index >= 0; $index--) {
            $line = $pairs[$index][$place];

            if (is_null($line)) {
                continue;
            }

            if ($isLast !== ($line->ending === LineEnding::NONE)) {
                $pairs[$index][$place] = new Line($line->text, $isLast ? LineEnding::NONE : $style);
            }

            $isLast = false;
        }

        return $pairs;
    }

    /**
     * Take in the endings the document changes so that no two are read back as one. Lines beside
     * the stretch whose ending changes become part of it, so that undo puts them back.
     *
     * @param  list<array{Line|null, Line|null}>  $pairs
     * @return array{list<array{Line|null, Line|null}>, int, int} The pairs, the row they start at
     *                                                            and the one after the last.
     */
    private function settle(array $pairs, int $from, int $end, Side $side): array
    {
        $first = $this->comparison->lineFrom($side, $from);
        $count = $this->comparison->lineFrom($side, $end) - $first;
        [$start, $length, $lines] = $this->comparison->document($side)->settled($first, $count, $this->linesOf($pairs, $side));

        if ($start < $first) {
            $above = $this->comparison->rowOf($side, $start);
            $pairs = [...$this->pairsAsTheyAre($above, $from - $above), ...$pairs];
            $from = $above;
        }

        if ($start + $length > $first + $count) {
            $below = $this->comparison->rowOf($side, $start + $length - 1) + 1;
            $pairs = [...$pairs, ...$this->pairsAsTheyAre($end, $below - $end)];
            $end = $below;
        }

        $place = $side === Side::LEFT ? 0 : 1;
        $next = 0;

        foreach ($pairs as $index => $pair) {
            if (! is_null($pair[$place])) {
                $pairs[$index][$place] = $lines[$next++];
            }
        }

        return [$pairs, $from, $end];
    }

    /**
     * Whether a side has no line at a row or below it.
     */
    private function reachesEnd(int $row, Side $side): bool
    {
        return $this->comparison->lineFrom($side, $row) === count($this->comparison->document($side));
    }

    /**
     * @param  list<array{Line|null, Line|null}>  $pairs
     * @return list<Line>
     */
    private function linesOf(array $pairs, Side $side): array
    {
        return array_values(array_filter(
            array_column($pairs, $side === Side::LEFT ? 0 : 1),
            fn (?Line $line) => ! is_null($line),
        ));
    }

    /**
     * @return list<array{Line|null, Line|null}>
     */
    private function pairsAsTheyAre(int $from, int $count): array
    {
        return array_map(fn (Row $row) => [
            is_null($row->left) ? null : $this->comparison->left->line($row->left),
            is_null($row->right) ? null : $this->comparison->right->line($row->right),
        ], $this->comparison->rows($from, $count));
    }
}
