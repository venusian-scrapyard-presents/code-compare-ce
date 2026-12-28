<?php

namespace App\Folders;

/**
 * One folder level as it was read: its entries in name order, or the reason it could not be read.
 *
 * Reading needs only a path and the settings, and gives plain data, so it can run in a worker. The
 * app's own temporary files are no entries, and those that are stale are removed as the folder is read.
 */
readonly class Listing
{
    /**
     * @param  list<Entry>  $entries
     * @param  bool|null  $caseSensitive  Whether the location tells names apart by letter case alone;
     *                                    null when no entry has a name that could show it.
     */
    public function __construct(
        public string $path,
        public array $entries,
        public ?ReadError $error = null,
        public ?bool $caseSensitive = null,
    ) {}

    /**
     * Whether names on two sides are told apart by letter case. That takes both locations, and a side
     * that is absent or could not show it goes along with the other.
     */
    public static function tellCaseApart(?self $left, ?self $right): bool
    {
        $known = array_filter([$left?->caseSensitive, $right?->caseSensitive], is_bool(...));

        return $known && ! in_array(false, $known, true);
    }

    /**
     * Read the direct children of a folder.
     *
     * @param  Leftovers  $leftovers  Which of the app's temporary files in it are stale.
     */
    public static function read(string $path, Settings $settings = new Settings, Leftovers $leftovers = new Leftovers): self
    {
        clearstatcache(true);

        if (! file_exists($path)) {
            return new self($path, [], ReadError::NOT_FOUND);
        }

        if (! is_dir($path)) {
            return new self($path, [], ReadError::NOT_A_FOLDER);
        }

        // Names can be listed without permission to look at what they name, which is of no use here.
        $names = is_executable($path) ? @scandir($path, SCANDIR_SORT_NONE) : false;

        if ($names === false) {
            return new self($path, [], ReadError::NOT_READABLE);
        }

        sort($names, SORT_STRING);
        $entries = [];

        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $entry = self::readEntry($path, $name, $settings->followLinks, $leftovers);

            if (! is_null($entry)) {
                $entries[] = $entry;
            }
        }

        return new self($path, $entries, caseSensitive: self::findCaseSensitivity($path, $entries));
    }

    /**
     * Look at one entry, or give null when it has gone since its name was listed, or is a temporary
     * file of the app. A stale one of those is removed. When it cannot be, it stays, and is no entry
     * all the same.
     */
    private static function readEntry(string $folder, string $name, bool $followLinks, Leftovers $leftovers): ?Entry
    {
        $path = self::join($folder, $name);
        $stat = @lstat($path);

        if ($stat === false) {
            return null;
        }

        if ($leftovers->owns($name, $stat)) {
            if ($leftovers->isStale($stat, time())) {
                @unlink($path);
            }

            return null;
        }

        $kind = EntryKind::ofMode($stat['mode']);
        $target = null;
        $error = null;

        if ($kind === EntryKind::LINK) {
            $target = @readlink($path) ?: null;

            if ($followLinks) {
                $followed = @stat($path);

                if ($followed === false) {
                    $error = ReadError::TARGET_NOT_FOUND;
                } else {
                    $stat = $followed;
                    $kind = EntryKind::ofMode($stat['mode']);
                    $error = $kind === EntryKind::FOLDER && self::leadsBack($folder, $path) ? ReadError::LEADS_BACK : null;
                }
            }
        }

        return new Entry(
            $name,
            $kind,
            $kind === EntryKind::FOLDER ? null : $stat['size'],
            $stat['mtime'],
            $target,
            $error,
        );
    }

    /**
     * Whether a link's target is one of the folders passed through to reach the link, links included.
     */
    private static function leadsBack(string $folder, string $link): bool
    {
        $target = realpath($link);

        while (true) {
            if (realpath($folder) === $target) {
                return true;
            }

            $above = dirname($folder);

            if ($above === $folder) {
                return false;
            }

            $folder = $above;
        }
    }

    /**
     * Ask the volume whether it tells names apart by case, by looking for an entry under its name in
     * the opposite case. Null when no entry has a plain letter in its name.
     *
     * @param  list<Entry>  $entries
     */
    private static function findCaseSensitivity(string $path, array $entries): ?bool
    {
        foreach ($entries as $entry) {
            $opposite = strtolower($entry->name) ^ strtoupper($entry->name) ^ $entry->name;

            if ($opposite === $entry->name) {
                continue;
            }

            return in_array($opposite, array_column($entries, 'name'), true)
                || @lstat(self::join($path, $opposite)) === false;
        }

        return null;
    }

    private static function join(string $folder, string $name): string
    {
        return rtrim($folder, '/').'/'.$name;
    }
}
