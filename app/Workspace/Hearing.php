<?php

namespace App\Workspace;

use Closure;
use WeakReference;

/**
 * What something listens to, for as long as it is there. Each listener that is handed out holds it weakly and
 * takes itself away once it is gone, so a view that was let go of leaves nothing behind where it listened.
 */
final class Hearing
{
    /** @var WeakReference<object> */
    private readonly WeakReference $who;

    /** @var list<Closure(): void> What stops each listener. */
    private array $stops = [];

    public function __construct(object $who)
    {
        $this->who = WeakReference::create($who);
    }

    /**
     * Listen to something.
     *
     * @param  callable(Closure): (Closure(): void)  $subscribe  Takes a listener and gives back what stops it,
     *                                                           as `Workspace::onChange()` does.
     * @param  Closure(object, mixed...): mixed  $heard  Given who listens, then what the listener is given. It
     *                                                   must be static, and must not hold who listens itself.
     */
    public function to(callable $subscribe, Closure $heard): void
    {
        $who = $this->who;
        $stop = null;
        $stop = $subscribe(static function (mixed ...$news) use ($who, $heard, &$stop): void {
            $there = $who->get();

            if (is_null($there)) {
                is_null($stop) || $stop();

                return;
            }

            $heard($there, ...$news);
        });

        $this->stops[] = $stop;
    }

    /**
     * Stop listening to everything.
     */
    public function stop(): void
    {
        [$stops, $this->stops] = [$this->stops, []];

        foreach ($stops as $stop) {
            $stop();
        }
    }
}
