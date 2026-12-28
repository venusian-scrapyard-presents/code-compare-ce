<?php

namespace Tests\Fixtures;

use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Filters;
use App\Folders\FolderRead;
use App\Folders\Listing;
use App\Folders\ReadError;
use App\Folders\Row;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Tree;

/**
 * Two folder trees written as nested arrays, which answer a comparison's reads without a disk.
 *
 * A nested array is a folder. A string is a file as `size` or `size@time`, or a link as `->target`.
 * A read error is a folder that cannot be opened.
 */
class MemoryFolders
{
    /** @var list<string> The left or right path of every folder read, in the order they were asked for. */
    public array $asked = [];

    public function __construct(
        public array $left,
        public array $right,
        public bool $caseSensitive = false,
    ) {}

    public function tree(?Settings $settings = null, ?Filters $filters = null): Tree
    {
        return new Tree('/left', '/right', $settings, $filters);
    }

    /**
     * A tree that has finished reading everything it reads by itself.
     */
    public function readTree(?Settings $settings = null, ?Filters $filters = null): Tree
    {
        return $this->finish($this->tree($settings, $filters));
    }

    /**
     * Answer reads until the tree asks for no more.
     */
    public function finish(Tree $tree): Tree
    {
        while ($reads = $tree->nextReads()) {
            foreach ($reads as $read) {
                $this->answer($tree, $read);
            }
        }

        return $tree;
    }

    public function answer(Tree $tree, FolderRead $read): void
    {
        $this->asked[] = $read->left ?? $read->right;

        foreach (Side::cases() as $side) {
            if (! is_null($path = $read->path($side))) {
                $tree->arrive($read, $side, $this->listing($side, $path));
            }
        }
    }

    public function listing(Side $side, string $path): Listing
    {
        [$base, $folder] = $side === Side::LEFT ? ['/left', $this->left] : ['/right', $this->right];

        foreach (array_filter(explode('/', substr($path, strlen($base)))) as $name) {
            $folder = $folder[$name] ?? ReadError::NOT_FOUND;
            $folder = is_string($folder) ? ReadError::NOT_A_FOLDER : $folder;

            if ($folder instanceof ReadError) {
                return new Listing($path, [], $folder);
            }
        }

        return self::level($folder, $path, $this->caseSensitive);
    }

    /**
     * One folder level as a listing.
     */
    public static function level(array $folder, string $path = '/level', bool $caseSensitive = false): Listing
    {
        $entries = [];

        foreach ($folder as $name => $contents) {
            $entries[] = self::entry((string) $name, $contents);
        }

        return new Listing($path, $entries, caseSensitive: $caseSensitive);
    }

    public static function entry(string $name, array|string|ReadError $contents): Entry
    {
        if (! is_string($contents)) {
            return new Entry($name, EntryKind::FOLDER, modified: 1000);
        }

        if (str_starts_with($contents, '->')) {
            return new Entry($name, EntryKind::LINK, 0, 1000, substr($contents, 2));
        }

        [$size, $modified] = [...explode('@', $contents), '1000'];

        return new Entry($name, EntryKind::FILE, (int) $size, (int) $modified);
    }

    /**
     * The row at a path of names, taking whichever side has each name.
     */
    public static function row(Tree $tree, string $path): ?Row
    {
        $row = $tree->root;

        foreach (explode('/', $path) as $name) {
            $row = array_find(
                $row->children,
                fn (Row $child) => $child->entry(Side::LEFT)?->name === $name || $child->entry(Side::RIGHT)?->name === $name,
            );

            if (is_null($row)) {
                return null;
            }
        }

        return $row;
    }

    /**
     * The names of the visible rows, indented by two spaces a level.
     *
     * @return list<string>
     */
    public static function shown(Tree $tree): array
    {
        return array_map(
            fn (Row $row) => str_repeat('  ', $row->level).$row->name(),
            $tree->visible(0, $tree->visibleCount()),
        );
    }
}
