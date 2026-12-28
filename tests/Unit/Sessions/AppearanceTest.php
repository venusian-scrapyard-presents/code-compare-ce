<?php

use App\Models\StoredSetting;
use App\Sessions\AppearanceChoice;
use App\Sessions\AppSettings;
use Surface\Contracts\Windowing\Appearance;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->settings = new AppSettings;
});

afterEach(fn () => StoredApp::end($this));

it('is light until something is chosen', function () {
    expect($this->settings->appearance())->toBe(AppearanceChoice::LIGHT);
});

it('is what was chosen last, stored by the toolkit\'s name for it', function (AppearanceChoice $choice) {
    $this->settings->rememberAppearance(AppearanceChoice::SYSTEM);
    $this->settings->rememberAppearance($choice);

    expect(new AppSettings()->appearance())->toBe($choice)
        ->and(StoredSetting::query()->firstWhere('key', 'appearance')->value)->toBe(Appearance::from($choice->value)->value);
})->with(AppearanceChoice::cases());

it('is light when what is stored is no choice', function (mixed $stored) {
    StoredSetting::query()->updateOrCreate(['key' => 'appearance'], ['value' => $stored]);

    expect($this->settings->appearance())->toBe(AppearanceChoice::LIGHT);
})->with(['sepia', 3]);

it('has a choice for each appearance a window can be given', function () {
    expect(array_column(AppearanceChoice::cases(), 'value'))->toEqualCanonicalizing(array_column(Appearance::cases(), 'value'))
        ->and(array_map(fn (AppearanceChoice $choice) => $choice->title(), AppearanceChoice::cases()))->toBe(['Light', 'Dark', 'System (auto)']);
});
