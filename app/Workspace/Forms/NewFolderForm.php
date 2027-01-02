<?php

namespace App\Workspace\Forms;

use App\Folders\Alterations\Item;
use App\Folders\Alterations\Making;
use App\Folders\Alterations\NewNames;
use App\Folders\Names;
use App\Folders\Row;
use App\Folders\Side;
use App\Workspace\FolderComparison;

/**
 * The name of a new folder, and the sides it is made on. It is made in the folder that is selected when that is
 * open, and otherwise beside what is selected.
 */
class NewFolderForm implements Form
{
    public string $name = '';

    /** The row of the folder it is made in. */
    public readonly Row $in;

    /** @var list<Side> The sides on which that folder is there. */
    public readonly array $offered;

    /** @var list<Side> Those it is made on. */
    public private(set) array $sides;

    public function __construct(private readonly FolderComparison $folders)
    {
        $current = $folders->selection->current();
        $row = ! is_null($current) && $folders->selection->has($current) ? $current : array_first($folders->selection->rows());

        $this->in = match (true) {
            is_null($row) => $folders->tree->root,
            $row->isFolder() && $row->isOpen => $row,
            default => $row->parent,
        };
        $this->offered = array_values(array_filter(Side::cases(), fn (Side $side) => ! is_null($folders->tree->path($this->in, $side))));
        $selected = is_null($row) ? [] : array_filter($this->offered, fn (Side $side) => $folders->selection->has($row, $side));
        $this->sides = array_values($selected ?: $this->offered);
    }

    public function choose(Side $side, bool $isChosen): void
    {
        $this->sides = array_values(array_filter($this->offered, fn (Side $one) => $one === $side ? $isChosen : in_array($one, $this->sides, true)));
    }

    /**
     * The full path of the folder it is made in, on a side.
     */
    public function place(Side $side): string
    {
        return $this->folders->tree->path($this->in, $side);
    }

    public function problem(): ?string
    {
        if ($this->name === '') {
            return null;
        }

        $key = Names::composed(Names::withoutCase($this->name));
        $there = array_find($this->sides, fn (Side $side) => array_any(
            $this->in->children,
            fn (Row $row) => ! is_null($entry = $row->entry($side)) && Names::composed(Names::withoutCase($entry->name)) === $key,
        ));

        return NewNames::problemWith($this->name) ?? (is_null($there) ? null : "There is something named “{$this->name}” on the {$there->word()} already.");
    }

    public function canStart(): bool
    {
        return $this->name !== '' && $this->sides !== [] && is_null($this->problem());
    }

    /**
     * @return list<Item>
     */
    public function items(): array
    {
        return array_map(function (Side $side): Item {
            $above = $this->in->relativePath($side);

            return new Item($this->in, $side, new Making($this->folders->tree->base($side), ltrim("{$above}/{$this->name}", '/')));
        }, $this->sides);
    }
}
