<?php

namespace App\Views;

use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use WeakReference;

/**
 * What a view has put off for the loop: at most one piece of work under each name. Asked for again before
 * it is done, a piece of work is done once all the same, which is how a view renders once for many changes.
 *
 * The loop is handed a weak hold of the view, so a view that was let go of is not kept until its work is due,
 * and that work is then not done.
 */
final class Later
{
    /** @var WeakReference<object> */
    private readonly WeakReference $who;

    /** @var array<string, Timer> What is put off, by its name. */
    private array $timers = [];

    public function __construct(object $who, private readonly LoopInterface $loop)
    {
        $this->who = WeakReference::create($who);
    }

    /**
     * Do something after a time, unless the same is put off already: that then stands as it is.
     *
     * @param  Closure(object): mixed  $work  Given the view. It must be static, and must not hold the view itself.
     */
    public function once(string $what, float $seconds, Closure $work): void
    {
        if (! isset($this->timers[$what])) {
            $this->putOff($what, $seconds, $work);
        }
    }

    /**
     * Do something after a time counted from now, whatever was put off under that name before.
     *
     * @param  Closure(object): mixed  $work  Given the view. It must be static, and must not hold the view itself.
     */
    public function anew(string $what, float $seconds, Closure $work): void
    {
        $this->cancel($what);
        $this->putOff($what, $seconds, $work);
    }

    public function isDue(string $what): bool
    {
        return isset($this->timers[$what]);
    }

    public function cancel(string $what): void
    {
        ($this->timers[$what] ?? null)?->cancel();
        unset($this->timers[$what]);
    }

    public function cancelAll(): void
    {
        array_map($this->cancel(...), array_keys($this->timers));
    }

    private function putOff(string $what, float $seconds, Closure $work): void
    {
        $who = $this->who;
        $later = WeakReference::create($this);

        $this->timers[$what] = $this->loop->at($seconds, static function () use ($who, $later, $what, $work): void {
            $later->get()?->done($what);

            if (! is_null($there = $who->get())) {
                $work($there);
            }
        });
    }

    /**
     * The work of a name is being done now, so the same can be put off again from within it.
     */
    private function done(string $what): void
    {
        unset($this->timers[$what]);
    }
}
