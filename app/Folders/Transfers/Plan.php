<?php

namespace App\Folders\Transfers;

use App\Folders\Count;
use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\PairedBy;
use App\Folders\QuickTests;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Tree;

/**
 * What copying or moving a selection comes to: every file, link and folder, where it goes and what it
 * replaces. The user is shown the plan and agrees to it, and that same plan is carried out.
 *
 * It holds what is selected on the side it takes from, and everything beneath selected folders there. It
 * goes on for as many rows at a time as it is told.
 */
class Plan implements Carrying, Count
{
    /** @var list<Item> Each folder before what is in it. */
    public private(set) array $items = [];

    /** Files and links. */
    public private(set) int $files = 0;

    public private(set) int $folders = 0;

    /** Bytes in the files. */
    public private(set) int $bytes = 0;

    /** How many files and links are there already on the other side. */
    public private(set) int $replaced = 0;

    /** How many of those are newer than what takes their place. */
    public private(set) int $newer = 0;

    /** Whether the filters hide something beneath a selected folder. */
    public private(set) bool $hasHidden = false;

    public private(set) array $unread = [];

    private readonly Selection $selection;

    private readonly QuickTests $times;

    /** @var list<array{list<Row>, int, bool}> Rows still to be looked at: a list, the place in it, and whether the folder that holds them is selected. */
    private array $left;

    /**
     * @param  Side  $to  The side the files go to. They are taken from the other one.
     * @param  bool  $includeHidden  Whether what the filters hide beneath selected folders goes too.
     */
    public function __construct(
        public readonly Tree $tree,
        Selection $selection,
        public readonly Action $action,
        public readonly Side $to,
        private readonly bool $includeHidden = false,
    ) {
        $this->selection = clone $selection;
        $this->times = new QuickTests($tree->settings->with(compareTimes: true));
        $this->left = [[$tree->root->children, 0, false]];
    }

    public function source(): string
    {
        return $this->tree->base($this->to->other());
    }

    public function target(): string
    {
        return $this->tree->base($this->to);
    }

    public function destination(): string
    {
        return ucfirst($this->to->word());
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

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
        $from = $this->to->other();

        if (is_null($entry = $row->entry($from))) {
            return;
        }

        if (! $this->tree->shows($row) || $row->isFiltered($from)) {
            $this->hasHidden = $this->hasHidden || $isBeneathSelected;

            if (! $this->includeHidden) {
                return;
            }
        }

        $isSelected = $isBeneathSelected || $this->selection->has($row, $from);

        // A link that the comparison follows is still a link, and nothing is taken from where it leads.
        $kind = is_null($entry->target) ? $entry->kind : EntryKind::LINK;

        if ($isSelected) {
            $this->add($row, $entry, $kind);
        }

        if ($row->children && $kind === EntryKind::FOLDER) {
            $this->left[] = [$row->children, 0, $isSelected];
        }
    }

    private function add(Row $row, Entry $entry, EntryKind $kind): void
    {
        $from = $this->to->other();
        $isFolder = $kind === EntryKind::FOLDER;
        $replaces = $isFolder || $row->pair->by === PairedBy::NAME_WITHOUT_EXTENSION ? null : $row->entry($this->to);
        $bytes = $kind === EntryKind::FILE ? $entry->size ?? 0 : 0;

        $this->items[] = new Item($row, $kind, $row->relativePath($from), $this->pathOnTarget($row), $bytes, $replaces, match (true) {
            $kind === EntryKind::OTHER => 'Only files, folders and links can be copied.',
            ! $isFolder => null,
            ! is_null($error = $row->error($from)) => $error->value,
            ! is_null($error = $row->error($this->to)) => "On the other side: {$error->value}",
            default => null,
        });

        $isFolder ? $this->folders++ : $this->files++;
        $this->bytes += $bytes;

        if (! is_null($replaces)) {
            $this->replaced++;
            $this->newer += $this->times->newerSide($row->pair) === $this->to ? 1 : 0;
        }

        if ($isFolder && ! $row->isRead) {
            $this->unread[] = $row;
        }
    }

    /**
     * The same path on the other side, by the names that are there when a pair is written in two ways.
     */
    private function pathOnTarget(Row $row): string
    {
        $name = $row->pair->by === PairedBy::NAME_WITHOUT_EXTENSION ? $row->name($this->to->other()) : $row->name($this->to);

        return $row->level > 0 ? $this->pathOnTarget($row->parent).'/'.$name : $name;
    }
}
