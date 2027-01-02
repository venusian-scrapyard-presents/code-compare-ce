<?php

use App\Drawing\Shaders;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Tests\Fixtures\StoredApp;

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
