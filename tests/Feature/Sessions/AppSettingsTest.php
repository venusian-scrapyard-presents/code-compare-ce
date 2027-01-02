<?php

use App\Folders\Contents\Method;
use App\Sessions\AppSettings;
use App\Sessions\ContentCompareChoice;
use App\Sessions\WindowFrame;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->settings = new AppSettings;
});

afterEach(fn () => StoredApp::end($this));

it('starts with the specified defaults', function () {
    expect($this->settings->windowFrame())->toBeNull()
        ->and($this->settings->homePanelShare())->toBe(0.2)
        ->and($this->settings->contentCompareChoice())->toEqual(new ContentCompareChoice(Method::BINARY, showResults: false))
        ->and($this->settings->recentFolders())->toBe([])
        ->and($this->settings->keepsBackups())->toBeFalse();
});

it('gives back what was remembered', function () {
    $frame = new WindowFrame(-20, 40, 1300, 900);
    $choice = new ContentCompareChoice(Method::RULES, showResults: true);

    $this->settings->rememberWindowFrame(new WindowFrame(0, 0, 10, 10));
    $this->settings->rememberWindowFrame($frame);
    $this->settings->rememberHomePanelShare(0.35);
    $this->settings->rememberContentCompareChoice($choice);

    $settings = new AppSettings;

    expect($settings->windowFrame())->toEqual($frame)
        ->and($settings->homePanelShare())->toBe(0.35)
        ->and($settings->contentCompareChoice())->toEqual($choice);
});

it('keeps no backup before saving over a file until it is told to, and remembers what it is told', function () {
    expect($this->settings->keepsBackups())->toBeFalse();

    $this->settings->rememberKeepsBackups(true);
    expect($this->settings->keepsBackups())->toBeTrue()
        ->and(new AppSettings()->keepsBackups())->toBeTrue();

    $this->settings->rememberKeepsBackups(false);
    expect(new AppSettings()->keepsBackups())->toBeFalse();
});

it('keeps the divider of home within a tenth and six tenths', function () {
    $this->settings->rememberHomePanelShare(0.02);
    expect($this->settings->homePanelShare())->toBe(0.1);

    $this->settings->rememberHomePanelShare(0.95);
    expect($this->settings->homePanelShare())->toBe(0.6);
});

it('lists recent folders newest first, each once, up to its limit', function () {
    $settings = new AppSettings(folderLimit: 3);

    foreach (['/a', '/b', '/a/', '/c', '', '/d'] as $folder) {
        $settings->rememberFolder($folder);
    }

    expect($settings->recentFolders())->toBe(['/d', '/c', '/a']);
});

it('keeps twenty recent folders by itself', function () {
    foreach (range(1, 21) as $number) {
        $this->settings->rememberFolder("/{$number}");
    }

    expect($this->settings->recentFolders())->toHaveCount(20)->not->toContain('/1');
});

it('takes the default for a stored value it cannot use', function () {
    $table = $this->app['db']->connection()->table('app_settings');

    foreach (['window_frame', 'home_panel_share', 'content_compare', 'recent_folders', 'keeps_backups'] as $key) {
        $table->insert(['key' => $key, 'value' => '"nonsense"']);
    }

    expect($this->settings->windowFrame())->toBeNull()
        ->and($this->settings->homePanelShare())->toBe(0.2)
        ->and($this->settings->contentCompareChoice())->toEqual(new ContentCompareChoice)
        ->and($this->settings->recentFolders())->toBe([])
        ->and($this->settings->keepsBackups())->toBeFalse();
});
