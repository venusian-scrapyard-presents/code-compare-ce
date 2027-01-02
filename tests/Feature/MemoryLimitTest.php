<?php

use Tests\Fixtures\StoredApp;

afterEach(fn () => StoredApp::end($this));

it('has the memory limit of the config from the moment its providers are registered', function () {
    $before = ini_get('memory_limit');
    ini_set('memory_limit', '1999M');
    $this->app = StoredApp::boot();
    $limit = ini_get('memory_limit');
    ini_set('memory_limit', $before);

    expect($limit)->toBe((string) config('main.runtime_memory_limit'));
});
