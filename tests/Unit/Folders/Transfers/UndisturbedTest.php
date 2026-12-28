<?php

use App\Folders\Transfers\Undisturbed;

it('gives what the work gives, and lets its exception through', function () {
    expect(Undisturbed::run(fn () => 'done'))->toBe('done')
        ->and(fn () => Undisturbed::run(fn () => throw new DomainException('No.')))->toThrow(DomainException::class);
});

it('holds back a signal to stop until the work has ended', function () {
    if (! function_exists('pcntl_sigprocmask') || ! function_exists('posix_kill')) {
        expect(Undisturbed::run(fn () => true))->toBeTrue();

        return;
    }

    $heard = [];
    $before = [pcntl_async_signals(true), pcntl_signal_get_handler(SIGTERM)];
    pcntl_signal(SIGTERM, function () use (&$heard) {
        $heard[] = 'signal';
    });

    try {
        Undisturbed::run(function () use (&$heard) {
            posix_kill(getmypid(), SIGTERM);
            usleep(1000);
            $heard[] = 'work';
        });
        usleep(1000);
    } finally {
        pcntl_signal(SIGTERM, $before[1]);
        pcntl_async_signals($before[0]);
    }

    expect($heard)->toBe(['work', 'signal']);
});
