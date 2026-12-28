<?php

namespace App\Folders;

/**
 * The rows the view can scroll to, as one flat list: those the filters show, inside open
 * folders. The list is made when it is asked for and kept until something changes it.
 */
class VisibleRows
{
    /** @var list<Row>|null */
    private ?array $rows = null;

    /** @var array<int, int>|null Each row's place in the list, by row id. */
    private ?array $positions = null;

    public function __construct(
        private readonly Row $root,
        private Filters $filters,
    ) {}

    public function filter(Filters $filters): void
    {
        $this->filters = $filters;
        $this->forget();
    }

    /**
     * Drop the list, because a row may have appeared, moved or gone.
     */
    public function forget(): void
    {
        $this->rows = null;
        $this->positions = null;
    }

    public function count(): int
    {
        return count($this->all());
    }

    /**
     * @return list<Row>
     */
    public function range(int $from, int $count): array
    {
        $to = min($from + $count, $this->count());
        $from = max($from, 0);

        return $to > $from ? array_slice($this->all(), $from, $to - $from) : [];
    }

    public function positionOf(Row $row): ?int
    {
        if (is_null($this->positions)) {
            $this->positions = [];

            foreach ($this->all() as $position => $visible) {
                $this->positions[$visible->id] = $position;
            }
        }

        return $this->positions[$row->id] ?? null;
    }

    /**
     * @return list<Row>
     */
    private function all(): array
    {
        if (is_null($this->rows)) {
            $this->rows = [];
            $this->collect($this->root);
        }

        return $this->rows;
    }

    private function collect(Row $folder): void
    {
        foreach ($folder->children as $row) {
            if (! $row->isShownBy($this->filters)) {
                continue;
            }

            $this->rows[] = $row;

            if ($row->isOpen) {
                $this->collect($row);
            }
        }
    }
}
