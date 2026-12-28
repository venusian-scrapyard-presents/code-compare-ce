<?php

namespace App\Text\Alignment;

/**
 * Aligns a region that has no anchor in it, by Needleman–Wunsch global alignment: the rows are
 * chosen so that the closeness of every pair and the cost of every line left alone add up to the
 * most. On equal totals a pair comes first, then a left line alone, then a right line alone.
 */
readonly class GapFiller
{
    public function __construct(
        private Input $input,
        private Closeness $closeness,
    ) {}

    /**
     * The blocks of a region, given by the first line and the line after the last on each side.
     *
     * @return list<Block>
     */
    public function fill(int $left, int $leftEnd, int $right, int $rightEnd): array
    {
        $rows = $leftEnd - $left;
        $columns = $rightEnd - $right;

        if ($rows === 0 || $columns === 0) {
            return array_values(array_filter([
                $rows > 0 ? Block::leftOnly($left, $right, $rows) : null,
                $columns > 0 ? Block::rightOnly($left, $right, $columns) : null,
            ]));
        }

        return $this->blocks($this->moves($left, $rows, $right, $columns), $left, $rows, $right, $columns);
    }

    /**
     * The best first step from every place in the region, found from the end backwards so that
     * the steps can be followed from the top: `P` pairs the two lines, `L` leaves the left line
     * alone, `R` the right one.
     *
     * @return list<string> One string for each left line, one byte for each right line.
     */
    private function moves(int $left, int $rows, int $right, int $columns): array
    {
        $alone = $this->input->tuning->loneLine;
        $below = [];

        for ($column = 0; $column <= $columns; $column++) {
            $below[] = $alone * ($columns - $column);
        }

        $totals = $below;
        $moves = [];

        foreach ($this->closeness->rows($left, $left + $rows, $right, $right + $columns) as $line => $scores) {
            $row = $line - $left;
            $line = str_repeat('P', $columns);
            $beside = $alone * ($rows - $row);
            $totals[$columns] = $beside;

            for ($column = $columns - 1; $column >= 0; $column--) {
                $best = $below[$column + 1] + $scores[$column];
                $other = $below[$column] + $alone;

                if ($other > $best) {
                    $best = $other;
                    $line[$column] = 'L';
                }

                $other = $beside + $alone;

                if ($other > $best) {
                    $best = $other;
                    $line[$column] = 'R';
                }

                $totals[$column] = $beside = $best;
            }

            $moves[$row] = $line;
            [$below, $totals] = [$totals, $below];
        }

        return $moves;
    }

    /**
     * Follow the steps from the top of the region and gather rows of one kind into blocks.
     *
     * @param  array<int, string>  $moves
     * @return list<Block>
     */
    private function blocks(array $moves, int $left, int $rows, int $right, int $columns): array
    {
        $blocks = [];
        $row = $column = 0;

        while ($row < $rows && $column < $columns) {
            $move = $moves[$row][$column];
            $fromRow = $row;
            $fromColumn = $column;

            do {
                $row += $move === 'R' ? 0 : 1;
                $column += $move === 'L' ? 0 : 1;
            } while ($row < $rows && $column < $columns && $moves[$row][$column] === $move);

            $blocks[] = match ($move) {
                'P' => Block::paired($left + $fromRow, $right + $fromColumn, $row - $fromRow),
                'L' => Block::leftOnly($left + $fromRow, $right + $fromColumn, $row - $fromRow),
                'R' => Block::rightOnly($left + $fromRow, $right + $fromColumn, $column - $fromColumn),
            };
        }

        if ($row < $rows) {
            $blocks[] = Block::leftOnly($left + $row, $right + $column, $rows - $row);
        }

        if ($column < $columns) {
            $blocks[] = Block::rightOnly($left + $row, $right + $column, $columns - $column);
        }

        return $blocks;
    }
}
