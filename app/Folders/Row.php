<?php

namespace App\Folders;

/**
 * One row of the comparison: a pair, its status, and for a folder the rows beneath it.
 *
 * Views and commands read rows. Only the tree changes them, so that every ancestor stays true.
 */
class Row
{
    /** 0 for a row directly in the base folders, -1 for the base folders themselves. */
    public readonly int $level;

    /** Null for a folder, which has a set of statuses instead. */
    public ?Status $status = null;

    public ContentResult $contentResult = ContentResult::NOT_COMPARED;

    /** @var list<Row> In the order they are shown, hidden ones included. */
    public array $children = [];

    /** Whether the children are known. */
    public bool $isRead = false;

    public bool $isOpen = false;

    /** Whether the folder opens as soon as its children arrive. */
    public bool $opensWhenRead = false;

    /** Whether every folder beneath opens too, as it arrives. */
    public bool $opensBeneath = false;

    /** Whether the folder is read without having been opened. */
    public bool $isScanned = false;

    /** The number of the read under way, if there is one. */
    public ?int $reading = null;

    /** @var array<int, Listing> The listings of that read that have arrived, by side. */
    public array $arrived = [];

    /** @var array<int, ReadError|null> Why the last read failed, by side. */
    public array $readErrors = [];

    /** @var array<int, FilterVerdict|null> What the name filter says of each side that exists. */
    public array $verdicts = [];

    /** Whether the names of the children are told apart by letter case. */
    public bool $namesAreCaseSensitive = false;

    /** Whether the user wants it, and all that is beneath it, to count as the same. */
    public bool $isMarkedIgnored = false;

    /** What the children add up to; null for anything but a folder. */
    public ?Totals $beneath;

    public function __construct(
        public readonly int $id,
        public readonly ?Row $parent,
        public Pair $pair,
    ) {
        $this->level = is_null($parent) ? -1 : $parent->level + 1;
        $this->beneath = $this->isFolder() ? new Totals : null;
    }

    public function entry(Side $side): ?Entry
    {
        return $this->pair->entry($side);
    }

    /**
     * The name on a side, or on the other side when the row does not exist there.
     */
    public function name(Side $side = Side::LEFT): string
    {
        return ($this->pair->entry($side) ?? $this->pair->left ?? $this->pair->right)->name;
    }

    public function isFolder(): bool
    {
        return $this->pair->kind() === EntryKind::FOLDER;
    }

    /**
     * Whether there is a file on both sides, and so contents to compare.
     */
    public function hasContentsToCompare(): bool
    {
        return $this->pair->kind() === EntryKind::FILE && is_null($this->pair->onlySide());
    }

    /**
     * Whether it counts as the same whatever it holds: it was marked so, or a folder that it is in was.
     */
    public function isIgnored(): bool
    {
        return $this->isMarkedIgnored || ($this->parent?->isIgnored() ?? false);
    }

    public function isBeingRead(): bool
    {
        return ! is_null($this->reading);
    }

    public function error(Side $side): ?ReadError
    {
        return $this->entry($side)?->error ?? $this->readErrors[$side->value] ?? null;
    }

    public function hasError(): bool
    {
        return ! is_null($this->error(Side::LEFT)) || ! is_null($this->error(Side::RIGHT));
    }

    /**
     * The path from the base folder, or null on a side where the row does not exist.
     */
    public function relativePath(Side $side): ?string
    {
        if (is_null($entry = $this->entry($side))) {
            return null;
        }

        $above = $this->parent?->relativePath($side) ?? '';

        return $above === '' ? $entry->name : $above.'/'.$entry->name;
    }

    /**
     * Whether the name filter excludes the entry on one side.
     */
    public function isFiltered(Side $side): bool
    {
        return ($this->verdicts[$side->value] ?? null) === FilterVerdict::EXCLUDED;
    }

    /**
     * Whether the name filter excludes the row on every side it exists on.
     */
    public function isExcluded(): bool
    {
        return (is_null($this->pair->left) || $this->isFiltered(Side::LEFT))
            && (is_null($this->pair->right) || $this->isFiltered(Side::RIGHT));
    }

    /**
     * Whether a folder belongs in the comparison only if something beneath it does.
     */
    public function dependsOnContents(): bool
    {
        return $this->isFolder()
            && ! $this->isExcluded()
            && ! in_array(FilterVerdict::INCLUDED, $this->verdicts, true);
    }

    /**
     * The different statuses found in this row and beneath it.
     *
     * @return list<Status>
     */
    public function statuses(): array
    {
        return array_map(Status::from(...), array_keys(array_filter($this->contribution()->statuses)));
    }

    /**
     * How many files beneath this row have a status. A folder with nothing beneath it counts as one.
     */
    public function count(Status $status): int
    {
        return $this->contribution()->statuses[$status->value] ?? 0;
    }

    /**
     * Bytes on a side: a file's own, or all of a folder's once everything beneath it has been read.
     */
    public function size(Side $side): ?int
    {
        if (is_null($entry = $this->entry($side)) || ! $this->isFolder()) {
            return $entry?->size;
        }

        return ! $this->isRead || $this->hasError() || $this->beneath->unsized[$side->value] > 0
            ? null
            : $this->beneath->sizes[$side->value];
    }

    public function isShownBy(Filters $filters): bool
    {
        if (! $this->isFolder()) {
            return $filters->display->shows($this->status);
        }

        $totals = $this->contribution();

        return array_any($totals->statuses, fn (int $count, int $status) => match ($filters->folders) {
            FolderDisplay::ALWAYS => $count > 0,
            FolderDisplay::STRUCTURE => $count > 0 && $filters->display->shows(Status::from($status)),
            FolderDisplay::FILES => $count > $totals->empty[$status] && $filters->display->shows(Status::from($status)),
        });
    }

    /**
     * What this row adds to the totals of the folder that holds it.
     */
    public function contribution(): Totals
    {
        if ($this->isExcluded()) {
            return new Totals;
        }

        return $this->isFolder() ? $this->folderContribution() : $this->fileContribution();
    }

    private function fileContribution(): Totals
    {
        $totals = new Totals;
        $totals->statuses[$this->status->value] = 1;

        if ($this->pair->kind() === EntryKind::FILE) {
            foreach (Side::cases() as $side) {
                if (! $this->isFiltered($side)) {
                    $totals->sizes[$side->value] = $this->entry($side)->size ?? 0;
                }
            }
        }

        return $totals;
    }

    private function folderContribution(): Totals
    {
        $totals = clone $this->beneath;

        if (! $totals->hasStatuses() && ! is_null($status = $this->standing())) {
            $totals->statuses[$status->value] = 1;
            $totals->empty[$status->value] = $this->isRead && ! $this->hasError() ? 1 : 0;
        }

        if (! $this->isRead || $this->hasError()) {
            foreach (Side::cases() as $side) {
                $totals->unsized[$side->value] += is_null($this->entry($side)) ? 0 : 1;
            }
        }

        return $totals;
    }

    /**
     * The status of a folder with nothing beneath it, or null when it then has no place in the
     * comparison.
     */
    private function standing(): ?Status
    {
        $isUnknown = ! $this->isRead || $this->hasError();

        return match (true) {
            ! $isUnknown && $this->dependsOnContents() => null,
            $this->isIgnored() => Status::SAME,
            ! is_null($side = $this->pair->onlySide()) => Status::orphan($side),
            $isUnknown => Status::UNKNOWN,
            default => Status::SAME,
        };
    }
}
