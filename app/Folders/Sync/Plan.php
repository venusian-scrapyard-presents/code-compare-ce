<?php

namespace App\Folders\Sync;

use App\Folders\Count;
use App\Folders\Deletion\Plan as Deletions;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Plan as Transfers;
use App\Folders\Tree;

/**
 * What making the selected rows alike on both sides comes to: what is copied to each side, and what is deleted.
 * A selected folder stands for everything beneath it. What a filter hides is left alone.
 *
 * It sorts the rows by their status, and then has each kind of work planned as it is when the user asks for it
 * by itself. It goes on for as many rows at a time as it is told.
 */
class Plan implements Count
{
    /** @var array<int, Transfers> What is copied, by the side it goes to. */
    public readonly array $copies;

    public readonly Deletions $deletions;

    /** Whether the filters hide something beneath what is selected. */
    public private(set) bool $hasHidden = false;

    /** How many folders could not be read, so that nothing in them is done. */
    public private(set) int $unreadable = 0;

    public array $unread {
        get => [...$this->folders, ...array_merge(...array_map(fn (Count $plan) => $plan->unread, $this->plans()))];
    }

    /** @var list<Row> Folders on both sides that are still to be read. */
    private array $folders = [];

    /** @var list<array{list<Row>, int, bool}> Rows still to be looked at: a list, the place in it, and whether the folder that holds them is selected. */
    private array $left;

    private readonly Selection $selection;

    /** @var array<int, Selection> By the side they go to. */
    private array $toCopy = [];

    private readonly Selection $toDelete;

    /** Whether every row has been looked at, so that what is copied and deleted is known. */
    public private(set) bool $isSorted = false;

    public function __construct(
        public readonly Tree $tree,
        Selection $selection,
        public readonly Direction $direction,
    ) {
        $this->selection = clone $selection;
        $this->left = [[$tree->root->children, 0, false]];
        $this->toDelete = new Selection($tree);

        foreach (Side::cases() as $side) {
            $this->toCopy[$side->value] = new Selection($tree);
        }
    }

    public function isEmpty(): bool
    {
        return ! $this->isSorted || array_all($this->plans(), fn (Transfers|Deletions $plan) => $plan->isEmpty());
    }

    public function advance(int $rows): bool
    {
        while ($this->left && $rows > 0) {
            [$list, $place, $isSelected] = array_pop($this->left);

            if (isset($list[$place])) {
                $this->left[] = [$list, $place + 1, $isSelected];
                $this->sort($list[$place], $isSelected);
                $rows--;
            }
        }

        if ($this->left) {
            return false;
        }

        if (! $this->isSorted) {
            $this->isSorted = true;
            $this->copies = array_map(
                fn (Side $to) => new Transfers($this->tree, $this->toCopy[$to->value], Action::COPY, $to),
                Side::cases(),
            );
            $this->deletions = new Deletions($this->tree, $this->toDelete, array_values(array_filter([$this->direction->mirrored()])));
        }

        return array_all($this->plans(), fn (Count $plan) => $plan->advance($rows));
    }

    /**
     * @return list<Transfers|Deletions>
     */
    private function plans(): array
    {
        return $this->isSorted ? [...$this->copies, $this->deletions] : [];
    }

    private function sort(Row $row, bool $isBeneathSelected): void
    {
        $isSelected = $isBeneathSelected || $this->selection->has($row);

        if (! $this->tree->shows($row) || $row->isFiltered(Side::LEFT) || $row->isFiltered(Side::RIGHT)) {
            $this->hasHidden = $this->hasHidden || $isBeneathSelected;

            return;
        }

        $only = $row->pair->onlySide();

        if ($row->isFolder() && is_null($only)) {
            $this->enter($row, $isSelected);
        } elseif ($isSelected && ! $row->isIgnored()) {
            $status = is_null($only) ? $row->status : Status::orphan($only);
            $this->put($row, $status);
        } elseif ($row->children) {
            // Something in a folder on one side only can be selected without the folder.
            $this->left[] = [$row->children, 0, false];
        }
    }

    private function enter(Row $folder, bool $isSelected): void
    {
        if ($isSelected && $folder->hasError()) {
            $this->unreadable++;
        } elseif ($isSelected && ! $folder->isRead) {
            $this->folders[] = $folder;
        }

        if ($folder->children) {
            $this->left[] = [$folder->children, 0, $isSelected];
        }
    }

    private function put(Row $row, Status $status): void
    {
        if (! is_null($to = $this->direction->copiesTo($status))) {
            $this->toCopy[$to->value]->add($row, $to->other());
        } elseif (! is_null($on = $this->direction->deletesOn($status))) {
            $this->toDelete->add($row, $on);
        }
    }
}
