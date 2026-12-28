<?php

namespace App\Folders;

/**
 * What some rows come to on one side: how many files and folders there are, and their bytes.
 */
readonly class Tally
{
    /**
     * @param  int  $bytes  Those that are known. What is in a folder counts once, however many rows of it are counted.
     * @param  bool  $isComplete  Whether every size was known.
     */
    public function __construct(
        public int $files = 0,
        public int $folders = 0,
        public int $bytes = 0,
        public bool $isComplete = true,
    ) {}

    /**
     * Count the rows that exist on a side. Links count as files.
     *
     * @param  iterable<Row>  $rows
     */
    public static function of(iterable $rows, Side $side): self
    {
        $there = [];

        foreach ($rows as $row) {
            if (! is_null($row->entry($side))) {
                $there[$row->id] = $row;
            }
        }

        [$files, $folders, $bytes, $isComplete] = [0, 0, 0, true];

        foreach ($there as $row) {
            $row->isFolder() ? $folders++ : $files++;

            if (self::isBeneathAny($row, $there)) {
                continue;
            }

            $size = $row->size($side);
            $isComplete = $isComplete && ! is_null($size);
            $bytes += $size ?? $row->beneath?->sizes[$side->value] ?? 0;
        }

        return new self($files, $folders, $bytes, $isComplete);
    }

    /**
     * Count the files and links among some rows on both sides at once, as `of()` would count them a side at a
     * time once the folders were left out. It goes over the rows once and keeps none of them, which is what
     * a status bar over tens of thousands of rows needs.
     *
     * @param  iterable<Row>  $rows  Each once.
     * @param  Selection|null  $selectedIn  Counts a row only on the sides it is selected on there.
     * @return array{self, self} For the left side and the right.
     */
    public static function ofFiles(iterable $rows, ?Selection $selectedIn = null): array
    {
        [$leftFiles, $leftBytes, $leftIsComplete] = [0, 0, true];
        [$rightFiles, $rightBytes, $rightIsComplete] = [0, 0, true];

        // It is read straight from the pair: a call for each side of each row is most of the time this takes.
        foreach ($rows as $row) {
            $left = $row->pair->left;
            $right = $row->pair->right;

            if (($left ?? $right)->kind === EntryKind::FOLDER) {
                continue;
            }

            if (! is_null($left) && (is_null($selectedIn) || $selectedIn->has($row, Side::LEFT))) {
                $leftFiles++;
                $leftBytes += $left->size ?? 0;
                $leftIsComplete = $leftIsComplete && ! is_null($left->size);
            }

            if (! is_null($right) && (is_null($selectedIn) || $selectedIn->has($row, Side::RIGHT))) {
                $rightFiles++;
                $rightBytes += $right->size ?? 0;
                $rightIsComplete = $rightIsComplete && ! is_null($right->size);
            }
        }

        return [
            new self($leftFiles, 0, $leftBytes, $leftIsComplete),
            new self($rightFiles, 0, $rightBytes, $rightIsComplete),
        ];
    }

    /**
     * @param  array<int, Row>  $rows  By id.
     */
    private static function isBeneathAny(Row $row, array $rows): bool
    {
        for ($above = $row->parent; ! is_null($above); $above = $above->parent) {
            if (isset($rows[$above->id])) {
                return true;
            }
        }

        return false;
    }
}
