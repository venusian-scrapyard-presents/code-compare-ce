<?php

namespace App\Gigs;

use App\Text\RowRuns;
use App\Text\Saving\TextPair;
use parallel\Channel;
use parallel\Channel\Error\Closed;
use parallel\Channel\Error\Existence;
use parallel\Events;

/**
 * The way the rows of a comparison take to the window while a worker is still aligning. The worker tells of them as
 * it finds them, and whoever shows them takes what has arrived from time to time.
 *
 * Closing it is how the worker is told that nobody waits any more: the next time it has something to tell, it stops.
 */
class RowsOnTheWay
{
    /** What the worker finds it by. */
    public readonly string $name;

    private readonly Channel $channel;

    private bool $isClosed = false;

    public function __construct()
    {
        $this->name = 'rows '.bin2hex(random_bytes(8));
        $this->channel = Channel::make($this->name, Channel::Infinite);
    }

    /**
     * What the worker calls: it gives a way to tell of rows.
     *
     * @return callable(TextPair|null, RowRuns): void  The pair comes first, with no row in it yet.
     */
    public static function teller(string $name): callable
    {
        return function (?TextPair $pair, RowRuns $rows) use ($name): void {
            static $channel = null;

            try {
                $channel ??= Channel::open($name);
                $channel->send(serialize([$pair, $rows]));
            } catch (Closed|Existence) {
                throw new NobodyWaits;
            }
        };
    }

    /**
     * What has arrived since this was asked last, in order.
     *
     * @return list<array{TextPair|null, RowRuns}>
     */
    public function take(): array
    {
        $taken = [];

        if ($this->isClosed) {
            return $taken;
        }

        $events = new Events;
        $events->setBlocking(false);
        $events->addChannel($this->channel);

        while (! is_null($event = $events->poll()) && is_string($event->value)) {
            $taken[] = unserialize($event->value);
            $events->addChannel($this->channel);
        }

        return $taken;
    }

    public function close(): void
    {
        if (! $this->isClosed) {
            $this->isClosed = true;
            $this->channel->close();
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
