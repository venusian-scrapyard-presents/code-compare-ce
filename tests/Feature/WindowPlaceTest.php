<?php

use App\Sessions\AppSettings;
use App\Sessions\WindowFrame;
use App\Window\WindowPlaceKeeper;
use Surface\Contracts\Toolkits\Mail\Windows\WindowMoved;
use Surface\Contracts\Toolkits\Mail\Windows\WindowResized;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\WindowPlace;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Navigation\Navigator;
use Tests\Fixtures\ClockedLoop;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->settings = $this->app->make(AppSettings::class);
    $this->place = new WindowPlace(40, 60);

    // The window as the toolkit would give it, which says where it is.
    $window = Mockery::mock(MixedFunctionWindow::class);
    $window->shouldReceive('place')->andReturnUsing(fn () => $this->place);
    $kit = Mockery::mock(Kit::class);
    $kit->shouldReceive('window')->andReturn($window);
    $navigator = Mockery::mock(Navigator::class);
    $navigator->shouldReceive('attached')->andReturnUsing(fn (string $name) => $name === 'main');
    $navigator->shouldReceive('kit')->andReturn($kit);
    $this->app->registerInstance(Navigator::class, $navigator);

    $this->says = function (object $mail): void {
        $this->app['signals']->dispatch($mail);
    };
    $this->loop = ClockedLoop::make();
    $this->app->registerInstance('event-loop', $this->loop);
});

afterEach(function () {
    StoredApp::end($this);
});

it('opens the window as the config says until there is a place to remember', function () {
    $before = $this->app['config']->get('ui-toolkits.window');
    new WindowPlaceKeeper($this->app)->connect();

    expect($this->app['config']->get('ui-toolkits.window'))->toBe($before);
});

it('opens it where it was left', function () {
    $this->settings->rememberWindowFrame(new WindowFrame(-300, 20, 900, 640));
    new WindowPlaceKeeper($this->app)->connect();

    expect($this->app['config']->get('ui-toolkits.window'))->toMatchArray(['x' => -300, 'y' => 20, 'width' => 900, 'height' => 640]);
});

it('stores the last place and size once the window rests', function () {
    new WindowPlaceKeeper($this->app, rest: 0.5)->connect();
    ($this->says)(new WindowResized('main', 1000, 700));
    $this->loop->advance(0.4);
    $this->place = new WindowPlace(200, 210);
    ($this->says)(new WindowMoved('main', 200, 210));
    $this->loop->advance(0.4);
    expect($this->settings->windowFrame())->toBeNull();

    $this->loop->advance(0.1);
    expect($this->settings->windowFrame())->toEqual(new WindowFrame(200, 210, 1000, 700));
});

it('stores it when the app ends before the window has rested', function () {
    new WindowPlaceKeeper($this->app, rest: 60.0)->connect();
    ($this->says)(new WindowResized('main', 1000, 700));
    expect($this->settings->windowFrame())->toBeNull();

    $this->loop->defer(fn () => $this->loop->stop());
    $this->loop->run();
    expect($this->settings->windowFrame())->toEqual(new WindowFrame(40, 60, 1000, 700));
});

it('keeps the place it had while the window fills a display, and leaves other windows alone', function () {
    $this->settings->rememberWindowFrame($frame = new WindowFrame(10, 20, 900, 640));
    new WindowPlaceKeeper($this->app, rest: 0.5)->connect();
    ($this->says)(new WindowResized('settings', 300, 200));
    $this->place = null;
    ($this->says)(new WindowResized('main', 2560, 1440));
    $this->loop->advance(0.5);

    expect($this->settings->windowFrame())->toEqual($frame);
});
