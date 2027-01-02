<?php

namespace App\Workspace;

use App\Gigs\OpenOutside;
use Closure;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Hands the selected files and folders to other applications, and shows where they are.
 */
class OutsideApps
{
    public function __construct(
        private readonly Workspace $workspace,
        private readonly FolderQuestion $question,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
    ) {}

    /**
     * Open what is selected with the application the desktop has for it.
     */
    public function open(Tab $tab): void
    {
        $this->submit($tab, fn (array $paths) => new OpenOutside($paths));
    }

    /**
     * Have the user choose an application, and open what is selected with that.
     */
    public function openWith(Tab $tab): void
    {
        if (! $this->question->isAsking()) {
            $this->question->askApplication(function (?string $app) use ($tab): void {
                if (! is_null($app)) {
                    $this->submit($tab, fn (array $paths) => new OpenOutside($paths, $app));
                }
            });
        }
    }

    public function show(Tab $tab): void
    {
        $this->submit($tab, fn (array $paths) => new OpenOutside($paths, shows: true));
    }

    /**
     * The full paths of what is selected, those on the left first.
     *
     * @return list<string>
     */
    public static function paths(FolderComparison $folders): array
    {
        $paths = [[], []];

        foreach ($folders->picked() as [$row, $side]) {
            $paths[$side->value][] = $folders->tree->path($row, $side);
        }

        return array_merge(...$paths);
    }

    private function submit(Tab $tab, Closure $gig): void
    {
        if (! $tab->content instanceof FolderComparison || ($paths = self::paths($tab->content)) === []) {
            return;
        }

        $tell = function (?string $problem) use ($tab): void {
            if (! is_null($problem)) {
                $this->loop->at(0.0, function () use ($tab, $problem): void {
                    if ($tab->content instanceof FolderComparison) {
                        $tab->content->notify($problem);
                        $this->workspace->touch($tab);
                    }
                });
            }
        };

        $tab->content->notify(null);

        try {
            $this->pool->submit($gig($paths))->then($tell, fn (Throwable $e) => $tell($e->getMessage()));
        } catch (Throwable $e) {
            $tell($e->getMessage());
        }
    }
}
