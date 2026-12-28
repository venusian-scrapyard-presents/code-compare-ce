<?php

use App\Folders\Contents\Method;
use App\Sessions\AppSettings;
use App\Sessions\ContentCompareChoice;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
});

afterEach(fn () => StoredApp::end($this));

it('knows how contents were last compared, and that they never were', function () {
    $settings = new AppSettings;
    expect($settings->lastContentMethod())->toBeNull();

    $settings->rememberContentCompareChoice(new ContentCompareChoice(Method::BINARY));
    expect(new AppSettings()->lastContentMethod())->toBe(Method::BINARY);
});
