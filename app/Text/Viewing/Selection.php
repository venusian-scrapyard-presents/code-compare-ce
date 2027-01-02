<?php

namespace App\Text\Viewing;

use App\Text\Comparison;
use App\Text\Editing\Position;
use App\Text\Side;

/**
 * The caret and what is selected with it, on one side of a comparison. The caret's row is the current
 * one on both sides.
 *
 * What is selected is either one run of characters, from an anchor to the caret, or whole rows, which
 * may be in several groups. A place is a row and a byte offset into the line there; on a gap the offset
 * is 0.
 */
class Selection
{
    public private(set) Side $side = Side::LEFT;

    /** The caret. */
    public private(set) int $row = 0;

    public private(set) int $offset = 0;

    /** How far across the caret was before it went up or down, where the lines it passes may be shorter. */
    public ?float $wantedX = null;

    /** The other end of the selected characters, or the row the last group of rows began with. */
    private int $anchorRow = 0;

    private int $anchorOffset = 0;

    /** @var array<int, true>|null The rows selected whole, or null while characters are. */
    private ?array $rows = null;

    /** @var array<int, true> Those of them that are not of the last group. */
    private array $kept = [];

    /** @var array{VisibleRows, list<int>}|null What `rows()` answered last, and for which shown rows. */
    private ?array $answered = null;

    /**
     * Put the caret somewhere, with nothing selected.
     */
    public function place(Side $side, int $row, int $offset = 0): void
    {
        $this->side = $side;
        [$this->anchorRow, $this->anchorOffset] = [$row, $offset];
        $this->extendTo($row, $offset);
    }

    /**
     * Move the caret and select what is between it and the anchor.
     */
    public function extendTo(int $row, int $offset): void
    {
        [$this->row, $this->offset, $this->wantedX, $this->rows, $this->kept, $this->answered] = [$row, $offset, null, null, [], null];
    }

    /**
     * Select from one place to another, with the caret at the second.
     */
    public function select(Side $side, int $fromRow, int $fromOffset, int $row, int $offset): void
    {
        $this->place($side, $fromRow, $fromOffset);
        $this->extendTo($row, $offset);
    }

    /**
     * Select whole rows, with the caret on the last one that is given.
     *
     * @param  non-empty-list<int>  $rows  From the row the group begins with to the one it goes to.
     * @param  bool  $isMore  Whether the rows of earlier groups stay selected.
     */
    public function selectRows(Side $side, array $rows, bool $isMore = false): void
    {
        $this->kept = $isMore && $side === $this->side ? $this->rows ?? [] : [];
        $this->side = $side;
        $this->anchorRow = $rows[0];
        $this->group($rows);
    }

    /**
     * Have the last group of rows go somewhere else from where it began.
     *
     * @param  non-empty-list<int>  $rows  As for `selectRows()`.
     */
    public function extendRows(array $rows): void
    {
        $this->group($rows);
    }

    /**
     * Add a row to those selected, or take it out.
     */
    public function toggleRow(Side $side, int $row): void
    {
        if ($side !== $this->side || is_null($this->rows)) {
            $this->selectRows($side, [$row]);
        } elseif (isset($this->rows[$row])) {
            unset($this->rows[$row]);
            $this->answered = null;
            [$this->kept, $this->anchorRow, $this->row, $this->offset, $this->wantedX] = [$this->rows, $row, $row, 0, null];
        } else {
            $this->selectRows($side, [$row], isMore: true);
        }
    }

    /**
     * Whether whole rows are selected, not characters.
     */
    public function isOfRows(): bool
    {
        return ! is_null($this->rows);
    }

    public function isEmpty(): bool
    {
        return is_null($this->rows)
            ? $this->anchorRow === $this->row && $this->anchorOffset === $this->offset
            : $this->rows === [];
    }

    /**
     * The row the selection goes on from when it is extended.
     */
    public function anchorRow(): int
    {
        return $this->anchorRow;
    }

    /**
     * The two ends of the selection, the upper one first, each a row and an offset. Both are the caret
     * when nothing is selected.
     *
     * @return array{array{int, int}, array{int, int}}
     */
    public function ends(): array
    {
        if (! is_null($this->rows)) {
            $rows = array_keys($this->rows) ?: [$this->row];

            return [[min($rows), 0], [max($rows), 0]];
        }

        $ends = [[$this->anchorRow, $this->anchorOffset], [$this->row, $this->offset]];
        sort($ends);

        return $ends;
    }

    /**
     * What is selected of a row, as where it starts and ends. The end is null when the selection goes on
     * past the end of the line. Null when nothing is.
     *
     * @return array{int, int|null}|null
     */
    public function partOf(Side $side, int $row): ?array
    {
        if ($side !== $this->side || $this->isEmpty()) {
            return null;
        }

        if (! is_null($this->rows)) {
            return isset($this->rows[$row]) ? [0, null] : null;
        }

        [[$fromRow, $from], [$toRow, $to]] = $this->ends();

        if ($row < $fromRow || $row > $toRow) {
            return null;
        }

        return [$row === $fromRow ? $from : 0, $row === $toRow ? $to : null];
    }

    /**
     * Whether a place is in the selection.
     */
    public function covers(Side $side, int $row, int $offset): bool
    {
        $part = $this->partOf($side, $row);

        return ! is_null($part) && $offset >= $part[0] && (is_null($part[1]) || $offset <= $part[1]);
    }

    /**
     * The shown rows with something selected, in their order. A row whose very start is the end of the
     * selection has nothing selected.
     *
     * @return list<int>
     */
    public function rows(VisibleRows $shown): array
    {
        if ($this->isEmpty()) {
            return [];
        }

        if (! is_null($this->rows)) {
            if (($this->answered[0] ?? null) !== $shown) {
                $rows = array_keys($this->rows);
                $rows = $shown->hasAll() ? $rows : array_values(array_filter($rows, $shown->has(...)));
                sort($rows);
                $this->answered = [$shown, $rows];
            }

            return $this->answered[1];
        }

        [[$from], [$to, $end]] = $this->ends();

        return $shown->rows($from, $end === 0 && $to > $from ? $to - 1 : $to);
    }

    /**
     * The caret as a place the editing commands take.
     */
    public function position(Comparison $comparison): Position
    {
        $line = $this->row < count($comparison) ? $comparison->row($this->row)->line($this->side) : null;

        return is_null($line) ? Position::onGap($this->row) : Position::inLine($line, $this->offset);
    }

    /**
     * @param  non-empty-list<int>  $rows
     */
    private function group(array $rows): void
    {
        $this->rows = $this->kept + array_fill_keys($rows, true);
        $this->answered = null;
        [$this->row, $this->offset, $this->wantedX] = [array_last($rows), 0, null];
    }
}
