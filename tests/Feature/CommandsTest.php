<?php

use App\Commands\Command;
use App\Commands\Group;
use App\Commands\Registry;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Surface\Contracts\Windowing\StateMachines\ProvisioningStatus;
use Surface\Contracts\Windowing\WindowBridge;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\MenuBar;
use Surface\Toolkits\Navigation\Navigator;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = $this->app->make(Workspace::class);
    $this->registry = $this->app->make(Registry::class);
    $this->bar = fn (): MenuBar => $this->app['config']['ui-toolkits.menus.default'];
    $this->click = fn (string $id) => $this->app['signals']->dispatch(new MenuItemClicked('main', $id));
});

afterEach(function () {
    StoredApp::end($this);
    Mockery::close();
});

/**
 * The main window's kit as a toolkit gives it, over a stand-in for the window.
 */
function mainKit(object $app): Kit
{
    $window = Mockery::mock(MixedFunctionWindow::class)->shouldIgnoreMissing();
    $window->allows([
        'name' => 'main',
        'toolkit' => 'none',
        'status' => ProvisioningStatus::HYBRID,
        'bridge' => Mockery::mock(WindowBridge::class)->shouldIgnoreMissing(),
    ]);

    $bridge = new class($app) extends ToolkitLibraryConnectionBridge
    {
        public function toolkit(): string
        {
            return 'none';
        }

        protected function wireAPILibrary(): void {}
    };

    $kit = $bridge->kit($window);
    $app->make(Navigator::class)->attach($kit);

    return $kit;
}

it('runs a day of commands on a workspace with stored sessions', function () {
    $this->workspace->start(Session::folders('/work/old', '/work/new'));
    $this->registry->run('tabs.new');
    $this->workspace->start(Session::folders('/site/live', '/site/next'));
    $this->registry->run('tabs.previous');
    $this->registry->run('tabs.close');

    expect($this->workspace->tabs)->toHaveCount(1)
        ->and($this->workspace->active->title())->toBe('live ↔ next');

    $this->registry->run('tabs.home');
    $recent = $this->app->make(Sessions::class)->recent();

    expect(array_map(fn (Session $session) => $session->title(), $recent))->toBe(['live ↔ next', 'old ↔ new']);

    $this->workspace->start($recent[1]);
    $this->registry->run('tabs.close');

    expect($this->workspace->active->kind())->toBe(TabKind::HOME)
        ->and(array_map(fn (Session $session) => $session->title(), $this->app->make(Sessions::class)->recent()))
        ->toBe(['old ↔ new', 'live ↔ next']);
});

it('opens the window with a menu bar made of the registered commands', function () {
    $bar = ($this->bar)();
    $titles = array_map(fn (Menu $menu) => $menu->title, $bar->menus());

    expect($titles)->toBe(['', 'File', 'Edit', 'Window'])
        ->and($bar->menus()[0]->application)->toBeTrue();

    foreach ($this->registry->all() as $command) {
        $item = $bar->findById($command->id);

        // The window opens on home, which the commands of other kinds of tab do not belong to.
        if (! in_array($command->tab, [null, TabKind::HOME], true)) {
            expect($item)->toBeNull();

            continue;
        }

        expect($item)->toBeInstanceOf(Item::class)
            ->and($item->label)->toBe($command->title)
            ->and($item->shortcut?->toSpec())->toBe($command->shortcut)
            ->and($item->enabled)->toBe($this->registry->isEnabled($command->id));
    }
});

it('runs the command of a menu item that was clicked', function () {
    ($this->click)('tabs.new');
    expect($this->workspace->tabs)->toHaveCount(2);

    ($this->click)('tabs.close');
    expect($this->workspace->tabs)->toHaveCount(1);
});

it('leaves alone a menu item that is no command, and one that is not enabled', function () {
    ($this->click)('standard.hide');
    ($this->click)('tabs.close');

    expect($this->workspace->tabs)->toHaveCount(1);
});

it('keeps the bar of the open window true as the workspace changes', function () {
    $kit = mainKit($this->app);
    $enabled = fn (string $id) => $kit->menu()->findById($id)->enabled;

    expect($enabled('tabs.close'))->toBeFalse()
        ->and($enabled('tabs.next'))->toBeFalse();

    ($this->click)('tabs.new');

    expect($enabled('tabs.close'))->toBeTrue()
        ->and($enabled('tabs.next'))->toBeTrue();
});

it('opens a window with a bar that is true of what happened before it', function () {
    $this->workspace->newTab();

    expect(mainKit($this->app)->menu()->findById('tabs.next')->enabled)->toBeTrue();
});

it('leaves the bar as it is when a change makes no difference to it', function () {
    $kit = mainKit($this->app);
    $this->workspace->newTab();
    $bar = $kit->menu();
    $this->workspace->touch($this->workspace->active);

    expect($kit->menu())->toBe($bar);
});

it('shows the commands of a kind of tab only while such a tab is active', function () {
    $kit = mainKit($this->app);
    $this->registry->add(new Command(
        id: 'folders.try',
        title: 'Try',
        group: Group::EDIT,
        run: fn (Workspace $workspace) => $workspace->newTab(),
        tab: TabKind::FOLDERS,
    ));
    $inEdit = function () use ($kit) {
        $edit = array_find($kit->menu()->menus(), fn (Menu $menu) => $menu->title === 'Edit');

        return array_any($edit->items, fn (object $item) => $item instanceof Item && $item->id === 'folders.try');
    };

    $this->workspace->start(Session::folders('/a', '/b'));
    expect($inEdit())->toBeTrue()
        ->and($kit->menu()->findById('standard.copy'))->not->toBeNull();

    $this->workspace->home();
    expect($inEdit())->toBeFalse();
});
