<?php

namespace Tests\Fixtures;

use Voyager\Contracts\IOPools\WaiterBackendDriver;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Voyager\IOPools\ResourceRegistry;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;

/**
 * The framework's event loop, turned by a test one turn at a time.
 */
class TurnedLoop extends EventLoop
{
    public static function make(WaiterBackendDriver $waiter = new StreamSelectWaiterBackend): static
    {
        $registry = new ResourceRegistry;

        return new static($registry, new LoopWaiter($registry, $waiter, 1_000_000), new GuzzlePromiseEngine);
    }

    /**
     * A settled promise is heard in one turn, and what that puts off for the next turn is done in a second.
     */
    public function turns(int $count = 2): void
    {
        while ($count-- > 0) {
            $turned = false;

            $this->defer(function () use (&$turned) {
                $turned = true;
            });

            $this->until(function () use (&$turned) {
                return $turned;
            });
        }
    }
}
