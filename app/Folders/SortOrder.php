<?php

namespace App\Folders;

/**
 * The order of the rows in a folder: by a column, as one side has it, folders always first.
 */
readonly class SortOrder
{
    public function __construct(
        public SortColumn $column = SortColumn::NAME,
        public Side $side = Side::LEFT,
        public bool $descending = false,
    ) {}

    /**
     * The order after a click on a column header: ascending, or reversed if it was already sorted so.
     */
    public function clicked(SortColumn $column, Side $side): self
    {
        $again = $this->column === $column && $this->side === $side;

        return new self($column, $side, $again && ! $this->descending);
    }

    /**
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    public function sort(array $rows): array
    {
        $folders = [];
        $others = [];

        foreach ($rows as $row) {
            if ($row->isFolder()) {
                $folders[] = $row;
            } else {
                $others[] = $row;
            }
        }

        return [
            // A folder's size changes for as long as it is being read, so it does not decide its place.
            ...$this->arrange($folders, $this->column === SortColumn::SIZE ? SortColumn::NAME : $this->column),
            ...$this->arrange($others, $this->column),
        ];
    }

    /**
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    private function arrange(array $rows, SortColumn $column): array
    {
        $names = array_map(fn (Row $row) => Names::composed(Names::withoutCase($row->name($this->side))), $rows);

        // Sorting is stable, so names that count as equal numbers keep their plain order.
        asort($names, SORT_STRING);
        asort($names, SORT_NATURAL);

        if ($column !== SortColumn::NAME) {
            $order = $this->arrangeByValue($rows, array_keys($names), $column);
        } else {
            if ($this->descending && $this->column === SortColumn::NAME) {
                arsort($names, SORT_NATURAL);
            }

            $order = array_keys($names);
        }

        return array_map(fn (int $index) => $rows[$index], $order);
    }

    /**
     * Order by size or time, leaving equal rows in name order and rows without a value last.
     *
     * @param  list<Row>  $rows
     * @param  list<int>  $byName
     * @return list<int>
     */
    private function arrangeByValue(array $rows, array $byName, SortColumn $column): array
    {
        $values = [];
        $without = [];

        foreach ($byName as $index) {
            $entry = $rows[$index]->entry($this->side);
            $value = $column === SortColumn::SIZE ? $entry?->size : $entry?->modified;

            if (is_null($value)) {
                $without[] = $index;
            } else {
                $values[$index] = $value;
            }
        }

        $this->descending ? arsort($values, SORT_NUMERIC) : asort($values, SORT_NUMERIC);

        return [...array_keys($values), ...$without];
    }
}
