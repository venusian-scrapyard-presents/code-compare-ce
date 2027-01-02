<?php

namespace Tests\Fixtures;

use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\IOPools\Timers\ActionTimer;

/**
 * An event loop on a clock of its own. What is put off for a time waits until the test moves the clock that
 * far, however long the machine takes. What is put off for no time is done on the next turn.
 */
class ClockedLoop extends TurnedLoop
{
    private float $now = 0.0;

    /** @var list<array{float, Timer, float|null}> What is put off, when it is due on this clock, and how often it comes again. */
    private array $waiting = [];

    public function at(float $delay_s, callable $fire): Timer
    {
        if ($delay_s <= 0.0) {
            return parent::at(0.0, $fire);
        }

        $timer = new ActionTimer(0, $fire(...));
        $this->waiting[] = [$this->now + $delay_s, $timer, null];

        return $timer;
    }

    public function every(float $interval_s, callable $fire, string $name): Timer
    {
        $timer = new ActionTimer(0, $fire(...));
        $this->waiting[] = [$this->now + $interval_s, $timer, $interval_s];

        return $timer;
    }

    /**
     * Move the clock, and do on the way all that comes due, the earliest first.
     */
    public function advance(float $seconds): void
    {
        $until = $this->now + $seconds;
        $this->turns();

        while (! is_null($next = $this->next($until))) {
            [$this->now, $timer, $again] = $this->waiting[$next];
            unset($this->waiting[$next]);

            if (! is_null($again)) {
                $this->waiting[] = [$this->now + $again, $timer, $again];
            }

            $timer->fire();
            $this->turns();
        }

        $this->now = $until;
    }

    /**
     * The place of the earliest that is due by a time and was not cancelled, or null.
     */
    private function next(float $until): ?int
    {
        $this->waiting = array_values(array_filter($this->waiting, fn (array $one) => ! $one[1]->cancelled()));
        $next = null;

        foreach ($this->waiting as $place => [$due]) {
            // Sums of fractions of a second are not exact.
            if ($due <= $until + 1e-9 && (is_null($next) || $due < $this->waiting[$next][0])) {
                $next = $place;
            }
        }

        return $next;
    }
}
