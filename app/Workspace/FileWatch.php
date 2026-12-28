<?php

namespace App\Workspace;

use App\Text\Side;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Wakeable;
use Voyager\Contracts\IOPools\WakeReason;
use Voyager\IOPools\Waiter\Wakes\FileChange;

/**
 * Has the loop wake when another program changes a file of the text comparison in the active tab, while the
 * window stays where it is, and then has the files looked at as they are when the window comes to the front.
 *
 * The loop watches the file that was at a path when the watch began. A program that saves by putting a new
 * file in its place leaves the watch on the old one, so a file that has woken the loop is let go of and
 * watched anew.
 */
class FileWatch implements Wakeable
{
    /** @var array<string, true> The paths that have just woken the loop, and are left out once so that they are watched anew. */
    private array $resting = [];

    public function __construct(
        private readonly Workspace $workspace,
        private readonly DiskCheck $check,
        private readonly LoopInterface $loop,
    ) {}

    /**
     * Begin, where the loop can wait for a file to change. Whether it can is returned; where it cannot, the
     * files are looked at only when the window or the tab comes to the front.
     */
    public function connect(): bool
    {
        if (! $this->loop->supports(WakeReason::FILE_CHANGE)) {
            return false;
        }

        $this->loop->resource('codecompare.file-watch', $this);

        return true;
    }

    /**
     * The files to watch now: those of the active tab's text comparison that are on disk.
     *
     * @return list<FileChange>
     */
    public function wakes(): array
    {
        $text = $this->workspace->active->content;
        [$resting, $this->resting] = [$this->resting, []];

        if (! $text instanceof TextComparison || is_null($text->editing)) {
            return [];
        }

        $paths = array_unique(array_filter(array_map($text->path(...), Side::cases())));
        clearstatcache();

        return array_values(array_map(
            fn (string $path) => new FileChange($path),
            array_filter($paths, fn (string $path) => ! isset($resting[$path]) && is_file($path) && is_readable($path)),
        ));
    }

    /**
     * Files have changed. They are looked at on the loop's next turn, when the watches are as they should be
     * again, and the user is asked as when the window comes to the front.
     */
    public function woke(array $fired): void
    {
        foreach ($fired as $wake) {
            if ($wake instanceof FileChange) {
                $this->resting[$wake->path] = true;
            }
        }

        $tab = $this->workspace->active;

        $this->loop->defer(function () use ($tab): void {
            if ($this->workspace->active === $tab) {
                $this->check->check($tab);
            }
        });
    }
}
