<?php

use App\Commands\Registry;
use App\Main\Controllers\HomeController;
use App\Main\Controllers\SettingsController;
use App\Sessions\AppearanceChoice;
use App\Sessions\Session;
use App\Text\Editing\Position;
use App\Text\Side;
use App\Window\SettingsWindow;
use App\Window\WindowLook;
use App\Workspace\FilesInHand;
use App\Workspace\Questions;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\Mail\Windows\WindowCloseRequested;
use Surface\Contracts\Windowing\Appearance;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Toolkits\Navigation\WindowNavigation;
use Surface\Toolkits\ToolkitBridgeRepository;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Toolkits\Views\MountedView;
use Surface\Windowing\WindowBridgeRepository;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\StoredApp;

/*
 * What the app has its windows do, with a toolkit that only keeps what it was told.
 */

beforeEach(function () {
    $this->log = [];
    $this->open = ['main'];
    $this->shown = Appearance::DARK;
    $kitOf = function (string $name): Kit {
        $window = Mockery::mock(MixedFunctionWindow::class);
        $window->shouldReceive('close')->andReturnUsing(function () use ($name, $window): MixedFunctionWindow {
            $this->log[] = "close {$name}";

            return $window;
        });
        $kit = Mockery::mock(Kit::class);
        $kit->shouldReceive('window')->andReturn($window);
        $kit->shouldReceive('shownAppearance')->andReturnUsing(fn () => $this->shown);
        $kit->shouldReceive('setMenu')->andReturnUsing(function (MenuBar $bar) use ($kit): Kit {
            $this->bar = $bar;

            return $kit;
        });

        foreach (['bringForward' => 'forward', 'confirmClose' => 'confirm', 'setAppearance' => 'look'] as $method => $word) {
            $kit->shouldReceive($method)->andReturnUsing(function (mixed $with = null) use ($kit, $name, $word): Kit {
                $this->log[] = trim("{$word} {$name} ".($with instanceof Appearance ? $with->value : json_encode($with)), ' ');

                return $kit;
            });
        }

        return $kit;
    };
    $this->kits = ['main' => $kitOf('main'), 'settings' => $kitOf('settings')];
    $navigator = Mockery::mock(Navigator::class);
    $navigator->shouldReceive('attached')->andReturnUsing(fn (string $name) => in_array($name, $this->open, true));
    $navigator->shouldReceive('kit')->andReturnUsing(fn (string $name) => $this->kits[$name]);
    $navigator->shouldReceive('attach')->andReturnUsing(function () {
        $this->open[] = 'settings';

        return Mockery::mock(WindowNavigation::class);
    });
    $navigator->shouldReceive('go')->andReturnUsing(function (string $name, array $args = [], ?string $window = null): void {
        $this->log[] = "go {$name} in {$window}";
    });
    $navigator->shouldReceive('render')->andReturnUsing(function (string $view): MountedView {
        $this->log[] = "render {$view}";

        return new ReflectionClass(MountedView::class)->newInstanceWithoutConstructor();
    });
    $this->questions = new AnsweredQuestions;
    $this->files = new class extends FilesInHand
    {
        public bool $are = false;

        public ?Closure $then = null;

        public function areThere(): bool
        {
            return $this->are;
        }

        public function finish(Closure $then): void
        {
            $this->are ? $this->then = $then : $then();
        }
    };
    $this->app = StoredApp::boot(function ($app) use ($navigator): void {
        $app->registerInstance(FilesInHand::class, $this->files);
        $app->registerInstance(Navigator::class, $navigator);
        $app->registerInstance(Questions::class, $this->questions);
    });
    $this->workspace = $this->app->make(Workspace::class);
    $this->edit = function (): object {
        $tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
        $tab->content->load(EditedPairs::aligned(['a|a']));
        $tab->content->editing->insert(Side::LEFT, Position::inLine(0), 'x');
        $this->workspace->touch($tab);

        return $tab;
    };
});

afterEach(fn () => StoredApp::end($this));

it('has the window ask before it closes only while something would be lost', function () {
    $this->workspace->newTab();
    expect(array_last($this->log))->toBe('confirm main false');

    ($this->edit)();
    expect(array_last($this->log))->toBe('confirm main true');
});

it('keeps the window open when closing it is cancelled, and closes it once the text may go', function () {
    ($this->edit)();
    $this->questions->answers = ['Cancel'];
    $this->app['signals']->dispatch(new WindowCloseRequested('main'));
    expect($this->questions->asked)->toHaveCount(1)->and($this->log)->not->toContain('close main');

    $this->questions->answers = ['Discard'];
    $this->app['signals']->dispatch(new WindowCloseRequested('main'));
    expect($this->log)->toContain('close main');
});

it('keeps the window open until the files in hand are finished', function () {
    $this->files->are = true;
    $this->workspace->newTab();
    expect(array_last($this->log))->toBe('confirm main true');

    $this->app['signals']->dispatch(new WindowCloseRequested('main'));
    expect($this->log)->not->toContain('close main')->and($this->questions->asked)->toBe([]);

    ($this->files->then)();
    expect($this->log)->toContain('close main');
});

it('finishes the files in hand when the system tells the app to stop', function (bool $are) {
    $loop = $this->app->get('event-loop');
    $this->files->are = $are;
    $loop->defer(fn () => posix_kill(getmypid(), SIGTERM));
    $wasHeld = false;
    $loop->every(0.001, function () use (&$wasHeld): void {
        if (! is_null($this->files->then)) {
            $wasHeld = true;
            ($this->files->then)();
        }
    }, 'the worker');

    expect($loop->run())->toBe(143)->and($wasHeld)->toBe($are);
})->with(['with files in hand' => true, 'with none' => false])->skip(! function_exists('posix_kill'), 'This PHP sends no signals.');

it('leaves the closing of another window to it', function () {
    ($this->edit)();
    $this->app['signals']->dispatch(new WindowCloseRequested('settings'));

    expect($this->questions->asked)->toBe([]);
});

it('gives the open window another bar when what can be done changes', function () {
    ($this->edit)();
    expect($this->bar->findById('text.save'))->not->toBeNull();

    $this->questions->answers = ['Discard'];
    $this->app->make(Registry::class)->run('tabs.home');
    expect($this->bar->findById('text.save'))->toBeNull();
});

it('shows a chosen appearance in every window that is open, and remembers it', function () {
    $this->open[] = 'settings';
    $this->shown = Appearance::LIGHT;
    $dark = $this->app['config']['colors.window'];
    $this->app->make(WindowLook::class)->choose(AppearanceChoice::LIGHT);

    expect($this->log)->toContain('look main light', 'look settings light')
        ->and($this->app->make(WindowLook::class)->chosen())->toBe(Appearance::LIGHT)
        ->and($this->app['config']['colors.window'])->not->toBe($dark);
});

it('opens the settings in a window of their own, and brings that forward the next time', function () {
    $window = Mockery::mock(MixedFunctionWindow::class);
    $window->shouldReceive('open')->once()->andReturn(true);
    $bridge = Mockery::mock(WindowBridge::class);
    $bridge->shouldReceive('window')->with('settings')->andReturn($window);
    $bridges = Mockery::mock(WindowBridgeRepository::class);
    $bridges->shouldReceive('bridge')->andReturn($bridge);
    $this->app->registerInstance(WindowBridgeRepository::class, $bridges);
    $toolkit = Mockery::mock(ToolkitLibraryConnectionBridge::class);
    $toolkit->shouldReceive('kit')->andReturn($this->kits['settings']);
    $toolkits = Mockery::mock(ToolkitBridgeRepository::class);
    $toolkits->shouldReceive('forWindow')->andReturn($toolkit);
    $this->app->registerInstance(ToolkitBridgeRepository::class, $toolkits);

    $this->app->make(Registry::class)->run('app.settings');
    expect($this->log)->toContain('look settings dark', 'go /settings in settings')->not->toContain('forward settings null');

    $this->app->make(SettingsWindow::class)->open();
    expect($this->log)->toContain('forward settings null');
});

it('shows nothing when the settings window does not open', function () {
    $window = Mockery::mock(MixedFunctionWindow::class);
    $window->shouldReceive('open')->andReturn(false);
    $bridge = Mockery::mock(WindowBridge::class);
    $bridge->shouldReceive('window')->andReturn($window);
    $bridges = Mockery::mock(WindowBridgeRepository::class);
    $bridges->shouldReceive('bridge')->andReturn($bridge);
    $this->app->registerInstance(WindowBridgeRepository::class, $bridges);
    $this->app->make(SettingsWindow::class)->open();

    expect($this->open)->toBe(['main'])->and($this->log)->not->toContain('go /settings in settings');
});

it('closes the settings from their own menu bar, and no other window with that', function () {
    $this->open[] = 'settings';
    $this->app['signals']->dispatch(new MenuItemClicked('main', 'standard.close-window'));
    expect($this->log)->not->toContain('close settings');

    $this->app['signals']->dispatch(new MenuItemClicked('settings', 'standard.close-window'));
    expect($this->log)->toContain('close settings')->not->toContain('close main');
});

it('shows home in the colours of the window it opens in, and the settings in theirs', function () {
    $this->shown = Appearance::LIGHT;
    $dark = $this->app['config']['colors.window'];
    $this->app->make(HomeController::class)->index();
    $this->app->make(SettingsController::class)->index();

    expect($this->log)->toContain('render views.home.index', 'render views.settings.index')
        ->and($this->app['config']['colors.window'])->not->toBe($dark);
});
