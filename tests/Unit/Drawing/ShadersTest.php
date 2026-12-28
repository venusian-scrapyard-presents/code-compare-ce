<?php

use App\Drawing\Shaders;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Tests\Fixtures\StoredApp;

it('ships each shader compiled from its source as it is now', function () {
    $folder = dirname(__DIR__, 3).'/resources/shaders';
    $sources = array_map(basename(...), glob("{$folder}/*.{vert,frag}", GLOB_BRACE));

    expect($sources)->toHaveCount(count(ShaderRole::cases()) + 1)
        ->and(json_decode(file_get_contents("{$folder}/compiled.json"), true))
        ->toEqual(array_combine($sources, array_map(fn (string $source) => sha1_file("{$folder}/{$source}"), $sources)));

    foreach ($sources as $source) {
        $words = file_get_contents("{$folder}/{$source}.spv");

        // SPIR-V is whole words, and begins with its own number.
        expect(strlen($words) % 4)->toBe(0)
            ->and(unpack('V', $words)[1])->toBe(0x07230203);
    }
});

it('has a shader for every way a drawing is filled', function () {
    $app = StoredApp::boot();

    try {
        $set = Shaders::set();

        expect($set->name)->toBe('codecompare')
            ->and($app['config']['painting.shaders'])->toBe(['codecompare' => 'whole']);

        foreach (ShaderRole::cases() as $role) {
            expect($set->filling($role))->not->toBeNull();
        }
    } finally {
        StoredApp::end($this);
    }
});
