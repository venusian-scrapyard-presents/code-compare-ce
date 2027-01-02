<?php

use App\Folders\Transfers\Undisturbed;
use Symfony\Component\Process\Process;

it('gives what the work gives, and lets its exception through', function () {
    expect(Undisturbed::run(fn () => 'done'))->toBe('done')
        ->and(fn () => Undisturbed::run(fn () => throw new DomainException('No.')))->toThrow(DomainException::class);
});

/**
 * What a script says that runs in a process of its own, whose signals are nobody else's. None of them is
 * held back at first, whatever this process hands on.
 */
function saidApart(string $script): string
{
    $process = new Process([PHP_BINARY, '-r', "require 'vendor/autoload.php'; pcntl_sigprocmask(SIG_SETMASK, []); {$script}"], dirname(__DIR__, 4));
    $process->run();

    return $process->getErrorOutput().$process->getOutput();
}

it('holds back a signal to stop until the work has ended', function () {
    expect(saidApart(<<<'PHP'
        pcntl_signal(SIGTERM, function () { echo 'signal '; });
        App\Folders\Transfers\Undisturbed::run(function () {
            posix_kill(getmypid(), SIGTERM);
            pcntl_signal_dispatch();
            echo 'work ';
        });
        pcntl_signal_dispatch();
        PHP))->toBe('work signal ');
})->skip(! function_exists('pcntl_sigprocmask') || ! function_exists('posix_kill'), 'This PHP sends and blocks no signals.');

it('holds signals back until the last of two workers has ended, and not a moment longer', function () {
    // The order is fixed: one begins, the other begins, the one ends, the other ends.
    expect(saidApart(<<<'PHP'
        use parallel\Channel;
        use parallel\Runtime;

        $worker = function (Channel $begun, Channel $end): string {
            require_once 'vendor/autoload.php';

            return App\Folders\Transfers\Undisturbed::run(function () use ($begun, $end): string {
                $begun->send(true);
                $end->recv();
                pcntl_sigprocmask(SIG_BLOCK, [SIGWINCH], $held);

                return in_array(SIGTERM, $held, true) ? 'held' : 'let in';
            });
        };
        $channels = array_map(fn () => new Channel, range(1, 4));
        $one = (new Runtime)->run($worker, [$channels[0], $channels[1]]);
        $channels[0]->recv();
        $other = (new Runtime)->run($worker, [$channels[2], $channels[3]]);
        $channels[2]->recv();
        $channels[1]->send(true);
        echo $one->value(), ', ';
        $channels[3]->send(true);
        echo $other->value(), ', ';
        pcntl_sigprocmask(SIG_BLOCK, [SIGWINCH], $held);
        echo in_array(SIGTERM, $held, true) ? 'held' : 'let in';
        PHP))->toBe('held, held, let in');
})->skip(! function_exists('pcntl_sigprocmask') || ! extension_loaded('parallel'), 'This PHP blocks no signals or has no threads.');

it('lets signals in again after work that failed, and after work within work', function () {
    expect(saidApart(<<<'PHP'
        use App\Folders\Transfers\Undisturbed;

        $isHeld = function (): string {
            pcntl_sigprocmask(SIG_BLOCK, [SIGWINCH], $held);

            return in_array(SIGTERM, $held, true) ? 'held ' : 'let in ';
        };

        try {
            Undisturbed::run(fn () => throw new DomainException('No.'));
        } catch (DomainException) {
            echo $isHeld();
        }

        Undisturbed::run(function () use ($isHeld) {
            Undisturbed::run(fn () => null);
            echo $isHeld();
        });
        echo $isHeld();
        PHP))->toBe('let in held let in ');
})->skip(! function_exists('pcntl_sigprocmask'), 'This PHP blocks no signals.');
