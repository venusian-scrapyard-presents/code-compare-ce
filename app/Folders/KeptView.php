<?php

namespace App\Folders;

/**
 * Which rows are selected and which folders are open at one moment, to be put back once folders have been
 * read again. A row that went to the other side, or into a folder that is new there, is another row
 * afterwards; it is found by its names.
 */
class KeptView
{
    /** @var array<int, Row> By id. */
    private array $selected = [];

    /** @var array<int, Row> Open folders that have not been looked for with success, by id. */
    private array $open = [];

    /** @var array<int, Row|null> What each earlier row is now, by its id. */
    private array $found = [];

    /** @var array<int, array<string, Row>> The rows in a folder by kind and name, by the folder's id. */
    private array $named = [];

    public function __construct(
        private readonly Tree $tree,
        private readonly Selection $selection,
    ) {
        foreach (array_filter([$selection->current(), ...$selection->rows()]) as $row) {
            $this->selected[$row->id] = $row;
        }

        $this->keepOpen($tree->root);
    }

    /**
     * Put back what can be, and tell whether folders have to be read for the rest. Then it is to be called
     * once more when they are.
     */
    public function restore(): bool
    {
        [$this->found, $this->named] = [[], []];
        $mustRead = false;

        foreach ($this->open as $id => $folder) {
            if (is_null($now = $this->find($folder))) {
                continue;
            }

            unset($this->open[$id]);

            if ($now !== $folder) {
                $this->tree->open($now);
                $mustRead = $mustRead || ! $now->isOpen;
            }
        }

        $successors = array_filter(
            array_map($this->find(...), $this->selected),
            fn (?Row $now, int $id) => ! is_null($now) && $now->id !== $id,
            ARRAY_FILTER_USE_BOTH,
        );
        $this->selection->passOn($successors);
        $this->selected = array_diff_key($this->selected, $successors);

        return $mustRead;
    }

    /**
     * The row that stands now where an earlier one did, or null when there is none. It is known once
     * nothing more has to be read.
     */
    public function successor(Row $row): ?Row
    {
        return $this->find($row);
    }

    private function keepOpen(Row $folder): void
    {
        foreach ($folder->children as $row) {
            if ($row->isFolder()) {
                if ($row->isOpen) {
                    $this->open[$row->id] = $row;
                }

                $this->keepOpen($row);
            }
        }
    }

    /**
     * The row that stands where an earlier one did: the row itself while it is in the tree, or the one of
     * the same kind and name in the same folder.
     */
    private function find(Row $row): ?Row
    {
        if ($this->tree->row($row->id) === $row) {
            return $row;
        }

        if (! array_key_exists($row->id, $this->found)) {
            $folder = is_null($row->parent) ? null : $this->find($row->parent);
            $named = is_null($folder) ? [] : $this->named[$folder->id] ??= $this->name($folder);
            $keys = array_map(fn (Entry $entry) => $this->key($entry), array_filter([$row->entry(Side::LEFT), $row->entry(Side::RIGHT)]));
            $this->found[$row->id] = array_first(array_intersect_key($named, array_flip($keys)));
        }

        return $this->found[$row->id];
    }

    /**
     * @return array<string, Row>
     */
    private function name(Row $folder): array
    {
        $named = [];

        foreach ($folder->children as $row) {
            foreach (array_filter([$row->entry(Side::LEFT), $row->entry(Side::RIGHT)]) as $entry) {
                $named[$this->key($entry)] = $row;
            }
        }

        return $named;
    }

    private function key(Entry $entry): string
    {
        return "{$entry->kind->name}/{$entry->name}";
    }
}
