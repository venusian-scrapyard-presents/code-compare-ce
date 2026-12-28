<?php

use App\Commands\Registry;
use App\Drawing\ColorSets;
use App\Drawing\Palette;
use App\Window\WindowLook;
use App\Sessions\AppearanceChoice;
use App\Sessions\AppSettings;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Windows\WindowAppearanceChanged;
use Surface\Contracts\Windowing\Appearance;
use Surface\Toolkits\Menus\About;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\StandardItem;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\StoredApp;

/*
 * The settings without a window: the command and the menus, the choice, and the colours that follow it.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->window = fn (): string => $this->app['config']['colors.window'];
    $this->painted = fn (): int => Palette::configured()->color('window');
});

afterEach(fn () => StoredApp::end($this));

it('has Settings under About, with its key, in the place of the standard item', function () {
    $command = $this->app->make(Registry::class)->get('app.settings');
    $items = $this->app['config']['ui-toolkits.menus.default']->menus()[0]->items;

    expect($command->title)->toBe('Settings…')
        ->and($command->shortcut)->toBe('Primary+,')
        ->and($command->replaces)->toBe('standard.preferences')
        ->and($items[0])->toBeInstanceOf(About::class)
        ->and($items[1])->toBeInstanceOf(Item::class)
        ->and($items[1]->id)->toBe('app.settings')
        ->and($items[1]->shortcut->toSpec())->toBe('Primary+,')
        ->and($items[1]->enabled)->toBeTrue();
});

it('gives the settings a bar whose Close closes that window, and with no command on tabs', function () {
    $bar = $this->app['config']['ui-toolkits.menus.aliases.settings'];

    expect($bar->findById('standard.close-window'))->toBeInstanceOf(StandardItem::class)
        ->and($bar->findById('standard.close-window')->shortcut->toSpec())->toBe('Primary+W')
        ->and($bar->findById('app.quit'))->toBeInstanceOf(Item::class)
        ->and($bar->findById('tabs.close'))->toBeNull();

    // With no such window open there is nothing to close.
    $this->app['signals']->dispatch(new MenuItemClicked('settings', 'standard.close-window'));
});

it('starts light, and in what was chosen before', function () {
    expect($this->app['config']['ui-toolkits.window.appearance'])->toBe('light')
        ->and(($this->window)())->toBe('#FFFFFF');

    $this->app->make(AppSettings::class)->rememberAppearance(AppearanceChoice::DARK);
    $this->app->make(WindowLook::class)->connect();

    expect($this->app['config']['ui-toolkits.window.appearance'])->toBe('dark')
        ->and(($this->window)())->toBe('#1E1E1E')
        ->and(($this->painted)())->toBe(0xFF1E1E1E);
});

it('takes the colours for what the main window is drawn as, whatever made it so', function () {
    $this->app['signals']->dispatch(new WindowAppearanceChanged('main', Appearance::DARK));
    expect($this->app['config']['colors'])->toBe($this->app->make(ColorSets::class)->for(Appearance::DARK))
        ->and(($this->painted)())->toBe(0xFF1E1E1E);

    // The settings window says so too, and it is the main one that is painted.
    $this->app['signals']->dispatch(new WindowAppearanceChanged('settings', Appearance::LIGHT));
    expect(($this->window)())->toBe('#1E1E1E');

    $this->app['signals']->dispatch(new WindowAppearanceChanged('main', Appearance::LIGHT));
    expect(($this->window)())->toBe('#FFFFFF');
});

it('shows the choice that holds, and stores another as it is chosen', function () {
    $class = $this->app->make(Sharp::class)->view('views.settings.index');
    $view = new $class;

    expect($view->choices())->toBe(['Light', 'Dark', 'System (auto)'])
        ->and($view->place())->toBe(0);

    $view->choose(2);

    expect($view->place())->toBe(2)
        ->and($this->app->make(AppSettings::class)->appearance())->toBe(AppearanceChoice::SYSTEM);

    $view->render();
});
