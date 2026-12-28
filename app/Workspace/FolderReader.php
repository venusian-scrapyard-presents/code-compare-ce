<?php

namespace App\Workspace;

use App\Folders\FolderRead;
use App\Folders\Listing;
use App\Folders\ReadError;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Tree;
use Closure;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;
use WeakMap;

/**
 * Has workers read the folders that the trees of open tabs ask for, while the loop turns.
 *
 * It answers a tab from when a view first shows it until the tab closes. Whatever makes the tree want
 * something read, opening a folder or refreshing, only has to announce the change to the workspace.
 */
class FolderReader
{
    /** @var array<int, Tab> The tabs it answers, by id. */
    private array $followed = [];

    /** @var WeakMap<Tree, string> The folder each tree last had read. */
    private WeakMap $folders;

    /** @var list<array{Tab, Tree, FolderRead, Side, Listing}> What has come back and is not on its tree yet. */
    private array $arrived = [];

    private ?Timer $delivery = null;

    /** @var array<int, Tab> Tabs whose trees changed since the workspace was last told. */
    private array $changed = [];

    private ?Timer $news = null;

    /** When the workspace was last told, in seconds of the machine's steady clock. */
    private float $toldAt = 0.0;

    private bool $hasStopped = false;

    /**
     * @param  Closure(string, Settings): ShouldPool  $gig  Makes the gig that lists a folder.
     * @param  int  $atOnce  The most folders of one tree being read at a time.
     * @param  float  $tellEvery  The shortest time between two announcements, in seconds.
     */
    public function __construct(
        private readonly Workspace $workspace,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $gig,
        private readonly int $atOnce = 4,
        private readonly float $tellEvery = 0.05,
    ) {
        $this->folders = new WeakMap;
        $workspace->onChange($this->heard(...));

        // Nothing is heard from a worker once the loop has stopped, and none may be started then.
        $loop->onStop(function (): void {
            $this->hasStopped = true;
        });
    }

    /**
     * Read what a tab asks for from now on. Its comparison is begun if it has not been.
     */
    public function follow(Tab $tab): void
    {
        if (! isset($this->followed[$tab->id])) {
            $this->followed[$tab->id] = $tab;
            $this->answer($tab);
        }
    }

    /**
     * The folder being read for a tab, or null when none is.
     */
    public function current(Tab $tab): ?string
    {
        $tree = $this->treeOf($tab);

        return $tree?->isReading() ? $this->folders[$tree] ?? null : null;
    }

    private function heard(Change $change, Tab $tab): void
    {
        if ($change === Change::CLOSED) {
            unset($this->followed[$tab->id], $this->changed[$tab->id]);
        } elseif (isset($this->followed[$tab->id])) {
            $this->answer($tab);
        }
    }

    /**
     * Begin a comparison that has a folder and no tree yet, and read what the tree asks for. With one
     * folder that folder shows at once, as only there, and the comparison begins again when the other comes.
     */
    private function answer(Tab $tab): void
    {
        $comparison = $tab->content;

        if (! $comparison instanceof FolderComparison) {
            return;
        }

        if (is_null($comparison->tree) && $comparison->session->hasSide()) {
            if (! $this->hasStopped) {
                // All the workers are there before contents are to be compared.
                $this->pool->warm($this->atOnce);
            }

            $session = $comparison->session;
            $settings = $session->settings;
            $comparison->load(new Tree($session->left, $session->right, $settings->comparison, $settings->filters, $settings->sort));
            $this->tell($tab);
        }

        if (! is_null($comparison->tree)) {
            $this->read($tab, $comparison->tree);
        }
    }

    private function read(Tab $tab, Tree $tree): void
    {
        if ($this->hasStopped) {
            return;
        }

        foreach ($tree->nextReads($this->atOnce) as $read) {
            $this->folders[$tree] = $read->left ?? $read->right;

            foreach (Side::cases() as $side) {
                if (! is_null($path = $read->path($side))) {
                    $this->submit($path, $tree->settings, fn (Listing $listing) => $this->take($tab, $tree, $read, $side, $listing));
                }
            }
        }
    }

    /**
     * @param  Closure(Listing): void  $then  Called once, also when no worker could read the folder.
     */
    private function submit(string $path, Settings $settings, Closure $then): void
    {
        $failed = fn () => $then(new Listing($path, [], ReadError::NOT_READABLE));

        try {
            $this->pool->submit(($this->gig)($path, $settings))->then($then, $failed);
        } catch (Throwable) {
            $failed();
        }
    }

    /**
     * Keep a listing for the loop's next turn. What a promise's callback throws is seen by nobody.
     */
    private function take(Tab $tab, Tree $tree, FolderRead $read, Side $side, Listing $listing): void
    {
        $this->arrived[] = [$tab, $tree, $read, $side, $listing];

        if (! $this->hasStopped) {
            $this->delivery ??= $this->loop->at(0.0, $this->deliver(...));
        }
    }

    /**
     * Put what has come back on the trees, and read on. A tree no tab shows any more is let go.
     */
    private function deliver(): void
    {
        $this->delivery = null;
        [$arrived, $this->arrived] = [$this->arrived, []];
        $tabs = [];

        foreach ($arrived as [$tab, $tree, $read, $side, $listing]) {
            if (isset($this->followed[$tab->id]) && $this->treeOf($tab) === $tree) {
                $tree->arrive($read, $side, $listing);
                $tabs[$tab->id] = $tab;
            }
        }

        foreach ($tabs as $tab) {
            $this->read($tab, $this->treeOf($tab));
            $this->tell($tab);
        }
    }

    /**
     * Announce a tab's change, at once unless there was an announcement a moment ago.
     */
    private function tell(Tab $tab): void
    {
        $this->changed[$tab->id] = $tab;
        $this->news ??= $this->loop->at(
            max(0.0, $this->toldAt + $this->tellEvery - hrtime(true) / 1e9),
            $this->announce(...),
        );
    }

    private function announce(): void
    {
        $this->news = null;
        $this->toldAt = hrtime(true) / 1e9;
        [$changed, $this->changed] = [$this->changed, []];

        foreach ($changed as $tab) {
            $this->workspace->touch($tab);
        }
    }

    private function treeOf(Tab $tab): ?Tree
    {
        return $tab->content instanceof FolderComparison ? $tab->content->tree : null;
    }
}
