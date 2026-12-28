<?php

namespace App\Folders\Deletion;

use App\Folders\Count;
use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\NameFilter;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Tree;

/**
 * What deleting a selection comes to: every file, link and folder that goes, on each side it is deleted on.
 * The user is shown the plan and agrees to it, and that same plan is carried out.
 *
 * A selected file or link goes. A selected folder stands for what is in it. When the folder is open and
 * rows in it are selected too, only those rows are meant. A folder goes itself when it is selected and
 * nothing in it stays; one that keeps anything stays, whatever that is.
 *
 * It goes on for as many rows at a time as it is told.
 */
class Plan implements Count
{
    /** @var list<Item> What goes, in the order of the rows, the left side first. What is in a folder that goes is inside its item. */
    public private(set) array $items = [];

    /** How many files, links and folders go in all. */
    public private(set) int $count = 0;

    /** Whether the filters hide something beneath a selected folder. */
    public private(set) bool $hasHidden = false;

    public private(set) array $unread = [];

    /** @var array<int, array{int, int, int}> The files and links, the folders and the bytes that go, by side. */
    private array $amounts = [];

    private readonly Selection $selection;

    /** @var array<int, array<int, true>> The folders that hold a selected row, by side and row id. */
    private array $above = [];

    /** @var list<Side> The sides still to be gone over. */
    private array $ahead;

    /** @var list<Frame> The folders that are being gone over, the innermost last. */
    private array $frames = [];

    /**
     * @param  list<Side>  $sides  The sides to delete on.
     * @param  bool  $includeHidden  Whether what the filters hide beneath selected folders goes too.
     */
    public function __construct(
        public readonly Tree $tree,
        Selection $selection,
        public readonly array $sides,
        private readonly bool $includeHidden = false,
    ) {
        $this->selection = clone $selection;
        $this->ahead = array_values(array_filter(Side::cases(), fn (Side $side) => in_array($side, $sides, true)));

        foreach ($this->selection->rows() as $row) {
            foreach ($this->ahead as $side) {
                if ($this->selection->has($row, $side)) {
                    $this->markAbove($row, $side);
                }
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * The files and links that go on a side.
     */
    public function files(Side $side): int
    {
        return $this->amounts[$side->value][0] ?? 0;
    }

    public function folders(Side $side): int
    {
        return $this->amounts[$side->value][1] ?? 0;
    }

    /**
     * The bytes in the files that go on a side.
     */
    public function bytes(Side $side): int
    {
        return $this->amounts[$side->value][2] ?? 0;
    }

    public function advance(int $rows): bool
    {
        while ($rows > 0 && ($this->frames || $this->ahead)) {
            if (! $this->frames) {
                $this->frames[] = new Frame($this->tree->root->children, array_shift($this->ahead));
            }

            $frame = array_last($this->frames);

            if (! isset($frame->rows[$frame->at])) {
                $this->close(array_pop($this->frames));

                continue;
            }

            $this->look($frame, $frame->rows[$frame->at++]);
            $rows--;
        }

        return ! $this->frames && ! $this->ahead;
    }

    private function markAbove(Row $row, Side $side): void
    {
        for ($folder = $row->parent; ! is_null($folder) && ! isset($this->above[$side->value][$folder->id]); $folder = $folder->parent) {
            $this->above[$side->value][$folder->id] = true;
        }
    }

    private function look(Frame $frame, Row $row): void
    {
        $side = $frame->side;

        if (is_null($entry = $row->entry($side))) {
            return;
        }

        // A link that the comparison follows is still a link, and nothing is deleted where it leads.
        $kind = is_null($entry->target) ? $entry->kind : EntryKind::LINK;

        if (! $this->tree->shows($row) || $row->isFiltered($side)) {
            // The Finder's own file is nothing by itself: it goes with a folder that goes, and keeps none.
            if ($kind === EntryKind::FILE && $row->isFiltered($side) && NameFilter::isFindersOwn($entry->name)) {
                return;
            }

            $this->hasHidden = $this->hasHidden || $frame->isWithinSelected;

            if (! $this->includeHidden) {
                $frame->keeps = true;

                return;
            }
        }

        $isSelected = $this->selection->has($row, $side);
        $isWanted = $frame->covers || $isSelected;

        if ($kind === EntryKind::FOLDER) {
            $this->enter($frame, $row, $entry, $isSelected, $isWanted);
        } elseif (! $isWanted) {
            $frame->keeps = true;
        } else {
            $this->take($frame, $row, $entry, $kind);
        }
    }

    private function enter(Frame $frame, Row $row, Entry $entry, bool $isSelected, bool $isWanted): void
    {
        $holdsSelected = isset($this->above[$frame->side->value][$row->id]);

        if (! $isWanted && ! $holdsSelected) {
            $frame->keeps = true;

            return;
        }

        if ($isWanted && ! $row->isRead) {
            $this->unread[] = $row;
        }

        $this->frames[] = new Frame(
            $row->children,
            $frame->side,
            $isWanted && ! ($row->isOpen && $holdsSelected),
            $frame->isWithinSelected || $isSelected,
            $row,
            $entry,
            $isWanted,
        );
    }

    private function take(Frame $frame, Row $row, Entry $entry, EntryKind $kind): void
    {
        $bytes = $kind === EntryKind::FILE ? $entry->size ?? 0 : 0;
        $problem = $kind === EntryKind::OTHER ? 'Only files, folders and links can be deleted.' : null;

        $frame->items[] = new Item($row, $frame->side, $kind, $row->relativePath($frame->side), $entry, $bytes, problem: $problem);
        $frame->files++;
        $frame->bytes += $bytes;
        $frame->keeps = $frame->keeps || ! is_null($problem);
    }

    /**
     * Every row of a folder has been looked at. The folder goes whole when it is wanted and keeps nothing;
     * otherwise what goes in it is deleted by itself, and the folder stays.
     */
    private function close(Frame $frame): void
    {
        $above = array_last($this->frames);

        if (is_null($above)) {
            $this->items = [...$this->items, ...$frame->items];
            $this->amounts[$frame->side->value] = [$frame->files, $frame->folders, $frame->bytes];
            $this->count += array_sum(array_column($frame->items, 'count'));

            return;
        }

        $folder = $frame->folder;
        $path = $folder->relativePath($frame->side);
        $error = $folder->error($frame->side);

        if ($frame->isWanted && ! is_null($error)) {
            // What is in it is not known, so it stays, and that is told.
            $above->add([...$frame->items, new Item($folder, $frame->side, EntryKind::FOLDER, $path, $frame->entry, problem: $error->value)], $frame->files, $frame->folders + 1, $frame->bytes);
            $above->keeps = true;
        } elseif ($frame->isWanted && ! $frame->keeps && $folder->isRead) {
            $above->add([new Item($folder, $frame->side, EntryKind::FOLDER, $path, $frame->entry, inside: $frame->items)], $frame->files, $frame->folders + 1, $frame->bytes);
        } else {
            $above->add($frame->items, $frame->files, $frame->folders, $frame->bytes);
            $above->keeps = true;
        }
    }
}
