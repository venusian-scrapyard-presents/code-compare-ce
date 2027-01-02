<?php

use App\Drawing\ColorSets;
use App\Drawing\Palette;
use Surface\Contracts\Windowing\Appearance;
use Tests\Fixtures\StoredApp;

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

        foreach ([Palette::configured(), new Palette($app->make(ColorSets::class)->for(Appearance::LIGHT))] as $palette) {
            foreach ($names as $name) {
                expect($palette->color($name))->toBeInt();
            }
        }

        // What the toolkit in use says stands in place of the app's own.
        $toolkit = $app['config']['ui-toolkits.default'];
        $look = $app['config']["toolkits.{$toolkit}.colors"] ?? [];

        foreach ([[Appearance::LIGHT, array_diff_key($look, ['dark' => []])], [Appearance::DARK, $look['dark'] ?? []]] as [$shown, $own]) {
            expect(array_intersect_key($app->make(ColorSets::class)->for($shown), $own))->toEqual($own);
        }
    } finally {
        StoredApp::end($this);
    }
});
