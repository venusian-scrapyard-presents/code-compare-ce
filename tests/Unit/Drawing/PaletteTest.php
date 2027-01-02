<?php

use App\Drawing\Palette;

it('reads colours as the numbers drawing takes, opacity first', function () {
    $palette = new Palette(['plain' => '#A8CDF1', 'clear' => '#0A84FF30']);

    expect($palette->color('plain'))->toBe(0xFFA8CDF1)
        ->and($palette->color('clear'))->toBe(0x300A84FF);
});

it('refuses a colour nobody named', function () {
    new Palette([])->color('nothing');
})->throws(InvalidArgumentException::class, 'There is no colour [nothing].');

it('takes other colours, and tells whoever is still there', function () {
    $palette = new Palette(['plain' => '#A8CDF1']);
    $palette->color('plain');
    $told = [];
    [$stays, $goes] = [new stdClass, new stdClass];
    $tell = function (object $who) use (&$told, $palette): void {
        $told[] = [spl_object_id($who), $palette->color('plain')];
    };
    $palette->onChange($stays, $tell);
    $palette->onChange($goes, $tell);
    unset($goes);

    $palette->take(['plain' => '#A8CDF1']);
    expect($told)->toBe([]);

    $palette->take(['plain' => '#102030']);
    expect($told)->toBe([[spl_object_id($stays), 0xFF102030]]);
});
