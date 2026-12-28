<?php

namespace App\Folders\Transfers;

use Closure;

/**
 * Lets a piece of work come to its end before the process heeds a signal to stop. An app that quits stops
 * its workers with one, and Control-C in a terminal goes to them too.
 */
class Undisturbed
{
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

        // What the work starts, such as a copy command, is left alone as well.
        pcntl_sigprocmask(SIG_BLOCK, [SIGTERM, SIGINT, SIGHUP], $before);

        try {
            return $work();
        } finally {
            pcntl_sigprocmask(SIG_SETMASK, $before);
        }
    }
}
