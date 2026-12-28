<?php

use App\Drawing\ColorSets;
use App\Drawing\Palette;
use Surface\Contracts\Windowing\Appearance;
use Tests\Fixtures\StoredApp;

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

it('has every colour, in every toolkit, for a light window and a dark one', function () {
    $app = StoredApp::boot();
    $colors = require $app->basePath('config/colors.php');
    $dark = $colors['dark'];
    unset($colors['dark']);
    $names = array_keys($colors);

    try {
        foreach (glob($app->basePath('config/toolkits/*.php')) as $file) {
            $look = require $file;

            $own = array_diff_key($look['colors'], ['dark' => []]);

            expect(array_keys($look))->toBe(['colors', 'text', 'sheet', 'scroll-bar', 'toolbar', 'symbols'])
                ->and($look['sheet'])->toBeIn(['canvas', 'pixels'])
                ->and(array_diff(array_keys($own), $names))->toBe([])
                ->and(array_keys($look['colors']['dark'] ?? $own))->toBe(array_keys($own))
                ->and(array_keys($look['text']))->toBe(['interface', 'code', 'numbers']);
        }

        expect(array_diff($names, array_keys($dark)))->toBe([])
            ->and(array_diff(array_keys($dark), $names))->toBe([]);

        foreach ([Palette::configured(), new Palette($app->make(ColorSets::class)->for(Appearance::DARK))] as $palette) {
            foreach ($names as $name) {
                expect($palette->color($name))->toBeInt();
            }
        }

        // What the toolkit in use says stands in place of the app's own.
        $toolkit = $app['config']['ui-toolkits.default'];
        $look = array_diff_key($app['config']["toolkits.{$toolkit}.colors"] ?? [], ['dark' => []]);
        expect(array_intersect_key($app['config']['colors'], $look))->toEqual($look);
    } finally {
        StoredApp::end($this);
    }
});
