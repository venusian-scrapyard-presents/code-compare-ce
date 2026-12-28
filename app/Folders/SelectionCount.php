<?php

namespace App\Folders;

/**
 * Counts what a selection stands for on each side: the selected rows, and everything beneath selected
 * folders. It goes on for as many rows at a time as it is told, so that a large tree holds nothing up.
 */
class SelectionCount implements Count
{
    /** @var array{int, int} Files and links, left and right. */
    public private(set) array $files = [0, 0];

    /** @var array{int, int} */
    public private(set) array $folders = [0, 0];

    /** @var array{int, int} Bytes in the files. */
    public private(set) array $bytes = [0, 0];

    /** Whether the filters hide something beneath a selected folder. */
    public private(set) bool $hasHidden = false;

    /** @var list<Row> Folders in the selection that are not read, so that what is in them is not counted. */
    public private(set) array $unread = [];

    private readonly Selection $selection;

    /** @var list<array{list<Row>, int, bool}> Rows still to be looked at: a list, the place in it, and whether the folder that holds them is selected. */
    private array $left;

    /**
     * @param  bool  $includeHidden  Whether rows hidden by the filters are counted too.
     */
    public function __construct(
        private readonly Tree $tree,
        Selection $selection,
        private readonly bool $includeHidden = false,
    ) {
        $this->selection = clone $selection;
        $this->left = [[$tree->root->children, 0, false]];
    }

    /**
     * Look at some more rows, and tell whether that was all of them.
     */
    public function advance(int $rows): bool
    {
        while ($this->left && $rows > 0) {
            [$list, $place, $isSelected] = array_pop($this->left);

            if (! isset($list[$place])) {
                continue;
            }

            $this->left[] = [$list, $place + 1, $isSelected];
            $this->look($list[$place], $isSelected);
            $rows--;
        }

        return ! $this->left;
    }

    private function look(Row $row, bool $isBeneathSelected): void
    {
        $isSelected = $isBeneathSelected || $this->selection->has($row);

        if (! $this->tree->shows($row)) {
            $this->hasHidden = $this->hasHidden || $isBeneathSelected;

            if (! $this->includeHidden) {
                return;
            }
        }

        if ($isSelected) {
            $this->count($row);
        }

        if ($row->children) {
            $this->left[] = [$row->children, 0, $isSelected];
        }
    }

    private function count(Row $row): void
    {
        foreach (Side::cases() as $side) {
            if (is_null($entry = $row->entry($side))) {
                continue;
            }

            if ($row->isFolder()) {
                $this->folders[$side->value]++;
            } else {
                $this->files[$side->value]++;
                $this->bytes[$side->value] += $entry->size ?? 0;
            }
        }

        if ($row->isFolder() && ! $row->isRead) {
            $this->unread[] = $row;
        }
    }
}
