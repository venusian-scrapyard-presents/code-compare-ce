<?php

namespace App\Folders;

/**
 * The app's own temporary files in a folder that is listed. None of them is an entry. One that is
 * stale was left behind when the app and its workers were killed together, and the listing removes it.
 */
readonly class Leftovers
{
    /**
     * @param  int  $staleAfter  The seconds since a temporary file last changed beyond which it is stale.
     */
    public function __construct(public int $staleAfter = 3600) {}

    /**
     * Whether something in a folder is a temporary file of the app: a file or a link under one of the
     * app's names. A folder of such a name is the user's, since the app makes none.
     *
     * @param  array<int|string, int>  $status  What is there itself, a link not followed.
     */
    public function owns(string $name, array $status): bool
    {
        return TemporaryName::matches($name)
            && in_array(EntryKind::ofMode($status['mode']), [EntryKind::FILE, EntryKind::LINK], true);
    }

    /**
     * Whether nothing writes a temporary file any more: it is a regular file whose status last changed
     * longer ago than the given time. A copy under way may carry the old modification time of its
     * source, but the system sets the time of the last change itself, so that one is always recent.
     *
     * @param  array<int|string, int>  $status  What is there itself, a link not followed.
     * @param  int  $now  The time it is, in seconds.
     */
    public function isStale(array $status, int $now): bool
    {
        return EntryKind::ofMode($status['mode']) === EntryKind::FILE
            && $now - $status['ctime'] > $this->staleAfter;
    }
}
