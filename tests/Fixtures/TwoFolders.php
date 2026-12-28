<?php

namespace Tests\Fixtures;

use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Listing;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Task;
use App\Folders\Tree;

/**
 * Two real folders, `left` and `right`, for what copies and moves files between them.
 */
class TwoFolders extends FolderFixture
{
    public function __construct()
    {
        parent::__construct();
        $this->folder('left');
        $this->folder('right');
    }

    /**
     * Make a file with the given text, and any folder missing above it.
     */
    public function write(string $name, string $text, int $modified = 1_000_000): string
    {
        $path = $this->file($name);
        file_put_contents($path, $text);
        touch($path, $modified);

        return $path;
    }

    /**
     * The task of putting something on the left at the same place on the right, where what is there now is
     * what is expected.
     */
    public function task(string $path, Action $action = Action::COPY, bool $expectsNothing = false): Task
    {
        $left = $this->at("left/{$path}");
        $kind = match (true) {
            is_link($left) => EntryKind::LINK,
            is_dir($left) => EntryKind::FOLDER,
            default => EntryKind::FILE,
        };

        return new Task(
            $action, $kind, $this->at('left'), $path, $this->at('right'), $path,
            $expectsNothing ? null : self::entry($this->at("right/{$path}")), '.codecompare-test',
        );
    }

    /**
     * What a listing says of a path, or null when nothing is there.
     */
    public static function entry(string $path): ?Entry
    {
        return is_dir(dirname($path))
            ? array_find(Listing::read(dirname($path))->entries, fn (Entry $entry) => $entry->name === basename($path))
            : null;
    }

    /**
     * The comparison of the two folders, with all of it read.
     */
    public function tree(mixed ...$settings): Tree
    {
        return $this->readOn(new Tree($this->at('left'), $this->at('right'), ...$settings));
    }

    public function readOn(Tree $tree): Tree
    {
        while ($reads = $tree->nextReads()) {
            foreach ($reads as $read) {
                foreach (Side::cases() as $side) {
                    if (! is_null($path = $read->path($side))) {
                        $tree->arrive($read, $side, Listing::read($path, $tree->settings));
                    }
                }
            }
        }

        return $tree;
    }

    /**
     * Everything beneath a folder: the text of a file, `->` and the target of a link, and `/` for a folder.
     *
     * @return array<string, string>
     */
    public function contents(string $name): array
    {
        $found = [];

        foreach (array_diff(scandir($this->at($name)), ['.', '..']) as $child) {
            $path = $this->at("{$name}/{$child}");

            if (is_link($path)) {
                $found[$child] = '->'.readlink($path);
            } elseif (is_dir($path)) {
                $found["{$child}/"] = '/';

                foreach ($this->contents("{$name}/{$child}") as $beneath => $text) {
                    $found["{$child}/{$beneath}"] = $text;
                }
            } else {
                $found[$child] = file_get_contents($path);
            }
        }

        return $found;
    }
}
