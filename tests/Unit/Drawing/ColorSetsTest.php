<?php

use App\Drawing\ColorSets;
use Surface\Contracts\Windowing\Appearance;

it('gives the set for what a window is drawn as', function () {
    $sets = new ColorSets(['text' => '#000000', 'window' => '#FFFFFF', 'dark' => ['text' => '#EEEEEE', 'window' => '#111111']]);

    expect($sets->for(Appearance::LIGHT))->toBe(['text' => '#000000', 'window' => '#FFFFFF'])
        ->and($sets->for(Appearance::DARK))->toBe(['text' => '#EEEEEE', 'window' => '#111111'])
        ->and($sets->for(Appearance::SYSTEM))->toBe($sets->for(Appearance::LIGHT));
});

it('puts the toolkit\'s own colours in the set they are for', function () {
    $sets = new ColorSets(
        ['text' => '#000000', 'window' => '#FFFFFF', 'dark' => ['text' => '#EEEEEE', 'window' => '#111111']],
        ['window' => '#FEFEFE', 'dark' => ['text' => '#DDDDDD']],
    );

    expect($sets->for(Appearance::LIGHT))->toBe(['text' => '#000000', 'window' => '#FEFEFE'])
        ->and($sets->for(Appearance::DARK))->toBe(['text' => '#DDDDDD', 'window' => '#111111']);
});
