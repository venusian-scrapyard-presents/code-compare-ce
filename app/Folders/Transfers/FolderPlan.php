<?php

namespace App\Folders\Transfers;

use App\Folders\Count;
use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Names;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Tree;

/**
 * What copying or moving the selection of one side to a folder outside the comparison comes to. What goes is
 * what a plan for the other side takes; where it goes, and what is there already, is found out here.
 */
class FolderPlan implements Carrying, Count
{
    public ?Side $to { get => null; }

    public private(set) array $items = [];

    /** Files and links. */
    public private(set) int $files = 0;

    public private(set) int $folders = 0;

    public private(set) int $bytes = 0;

    /** How many files and links are there already. */
    public private(set) int $replaced = 0;

    /** How many of those are newer than what takes their place. */
    public private(set) int $newer = 0;

    public bool $hasHidden { get => $this->chosen->hasHidden; }

    public array $unread { get => $this->chosen->unread; }

    private readonly Plan $chosen;

    private bool $isChosen = false;

    private int $next = 0;

    /** What is left out at the start of each path, with the `/` after it. */
    private string $common = '';

    /** @var array<int, string> Where each folder that goes is put, by its row's id. */
    private array $places = [];

    /** @var array<string, EntryKind> What is put at each place, by its path as a disk that ignores case has it. */
    private array $taken = [];

    /** @var array<int, string> Why nothing in a selected folder can go, by its row's id. */
    private array $barred = [];

    /**
     * @param  Side  $from  The side it is taken from.
     * @param  string  $folder  The full path of the folder it goes to.
     */
    public function __construct(
        public readonly Tree $tree,
        Selection $selection,
        public readonly Action $action,
        private readonly Side $from,
        private readonly string $folder,
        private readonly Structure $structure = Structure::RELATIVE,
        bool $includeHidden = false,
    ) {
        $this->chosen = new Plan($tree, $selection, $action, $from->other(), $includeHidden);
    }

    public function source(): string
    {
        return $this->tree->base($this->from);
    }

    public function target(): string
    {
        return $this->folder;
    }

    public function destination(): string
    {
        return '“'.basename($this->folder).'”';
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function advance(int $rows): bool
    {
        if (! $this->isChosen) {
            if (! $this->chosen->advance($rows)) {
                return false;
            }

            $this->isChosen = true;
            $this->common = $this->structure === Structure::RELATIVE ? $this->sharedFolders() : '';
        }

        for (; $rows > 0 && isset($this->chosen->items[$this->next]); $rows--) {
            $this->add($this->chosen->items[$this->next++]);
        }

        return ! isset($this->chosen->items[$this->next]);
    }

    /**
     * The folders that all the selected items are in.
     */
    private function sharedFolders(): string
    {
        $chosen = array_fill_keys(array_map(fn (Item $item) => $item->row->id, $this->chosen->items), true);
        $shared = null;

        foreach ($this->chosen->items as $item) {
            if (isset($chosen[$item->row->parent->id])) {
                continue;
            }

            $above = array_slice(explode('/', $item->from), 0, -1);
            $shared = is_null($shared) ? $above : array_slice($shared, 0, self::agreement($shared, $above));
        }

        return $shared ? implode('/', $shared).'/' : '';
    }

    /**
     * @param  list<string>  $one
     * @param  list<string>  $other
     */
    private static function agreement(array $one, array $other): int
    {
        for ($count = 0; isset($one[$count], $other[$count]) && $one[$count] === $other[$count]; $count++);

        return $count;
    }

    private function add(Item $item): void
    {
        $row = $item->row;
        $isFolder = $item->kind === EntryKind::FOLDER;
        $to = $this->placeOf($item);
        $there = $this->folder === '' ? null : Disk::look("{$this->folder}/{$to}");
        $replaces = is_null($there) || $isFolder ? null : $this->entryAt("{$this->folder}/{$to}", $there);

        if ($isFolder) {
            $this->places[$row->id] = $to;
        }

        $this->items[] = new Item($row, $item->kind, $item->from, $to, $item->bytes, $replaces, $this->problemWith($item, $to, $there));
        $this->taken[self::key($to)] ??= $item->kind;
        $isFolder ? $this->folders++ : $this->files++;
        $this->bytes += $item->bytes;

        if (! is_null($replaces)) {
            $this->replaced++;
            $this->newer += $replaces->modified > floor($row->entry($this->from)->modified ?? PHP_INT_MAX) + $this->tree->settings->timeTolerance ? 1 : 0;
        }
    }

    private function placeOf(Item $item): string
    {
        $name = basename($item->from);

        return match (true) {
            isset($this->places[$item->row->parent->id]) => $this->places[$item->row->parent->id].'/'.$name,
            $this->structure === Structure::NONE => $name,
            default => substr($item->from, strlen($this->common)),
        };
    }

    /**
     * @param  array<string, int>|null  $there
     */
    private function problemWith(Item $item, string $to, ?array $there): ?string
    {
        $isFolder = $item->kind === EntryKind::FOLDER;
        $taken = $this->taken[self::key($to)] ?? null;
        $kind = is_null($there) ? null : EntryKind::ofMode($there['mode']);

        return match (true) {
            $item->kind === EntryKind::OTHER => 'Only files, folders and links can be copied.',
            ! is_null($barred = $this->bar($item)) => $barred,
            $isFolder && ! is_null($error = $item->row->error($this->from)) => $error->value,
            ! is_null($taken) && ! ($isFolder && $taken === EntryKind::FOLDER) => 'Another of the items goes to the same place.',
            is_null($kind), $kind === $item->kind => null,
            $kind === EntryKind::FOLDER => 'There is a folder of this name in that folder.',
            default => 'There is something else of this name in that folder.',
        };
    }

    /**
     * Why an item cannot go because of a folder that does: into itself nothing can be put.
     */
    private function bar(Item $item): ?string
    {
        $above = $this->barred[$item->row->parent->id] ?? null;

        if (is_null($above) && $item->kind === EntryKind::FOLDER && ! isset($this->places[$item->row->parent->id])
            && Place::holds("{$this->source()}/{$item->from}", $this->folder)) {
            $above = 'The folder to put it in is inside this one.';
        }

        if (! is_null($above)) {
            $this->barred[$item->row->id] = $above;
        }

        return $above;
    }

    /**
     * @param  array<string, int>  $stat
     */
    private function entryAt(string $path, array $stat): ?Entry
    {
        $kind = EntryKind::ofMode($stat['mode']);

        return $kind === EntryKind::FOLDER
            ? null
            : new Entry(basename($path), $kind, $stat['size'], $stat['mtime'], $kind === EntryKind::LINK ? (@readlink($path) ?: null) : null);
    }

    private static function key(string $path): string
    {
        return Names::composed(Names::withoutCase($path));
    }
}
