<?php

namespace App\Folders\Transfers;

use Closure;
use parallel\Channel;
use parallel\Channel\Error\Existence;

/**
 * Lets a piece of work come to its end before the process heeds a signal to stop. An app that quits stops
 * its workers with one, and Control-C in a terminal goes to them too.
 *
 * On a Mac the signals a thread holds back are held back from the whole process. Workers that are threads
 * therefore count themselves: the first to begin holds the signals back, and the last to end lets them in.
 */
class Undisturbed
{
    /** How many are at work in this process, with the signals held back before the first began. It holds one such pair, which is taken out while it is changed. */
    private static ?Channel $atWork = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function run(Closure $work): mixed
    {
        if (! function_exists('pcntl_sigprocmask')) {
            return $work();
        }

        return PHP_OS_FAMILY === 'Darwin' && extension_loaded('parallel')
            ? self::together($work)
            : self::alone($work);
    }

    /**
     * Where each thread has signals of its own to hold back.
     */
    private static function alone(Closure $work): mixed
    {
        $before = self::holdBack();

        try {
            return $work();
        } finally {
            pcntl_sigprocmask(SIG_SETMASK, $before);
        }
    }

    private static function together(Closure $work): mixed
    {
        $atWork = self::$atWork ??= self::shared();
        [$count, $before] = $atWork->recv();
        $atWork->send([$count + 1, $count === 0 ? self::holdBack() : $before]);

        try {
            return $work();
        } finally {
            [$count, $before] = $atWork->recv();
            $count === 1 && pcntl_sigprocmask(SIG_SETMASK, $before);
            $atWork->send([$count - 1, $before]);
        }
    }

    /**
     * What the work starts, such as a copy command, is left alone as well.
     *
     * @return list<int> What was held back before.
     */
    private static function holdBack(): array
    {
        pcntl_sigprocmask(SIG_BLOCK, [SIGTERM, SIGINT, SIGHUP], $before);

        return $before;
    }

    /**
     * The one channel of this process, whichever thread comes first.
     */
    private static function shared(): Channel
    {
        try {
            $channel = Channel::make(self::class, 1);
            $channel->send([0, []]);

            return $channel;
        } catch (Existence) {
            return Channel::open(self::class);
        }
    }
}
