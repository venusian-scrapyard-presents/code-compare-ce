<?php

use App\Commands\Registry;
use App\Sessions\Session;
use App\Workspace\ContentCompare;
use App\Workspace\Deletions;
use App\Workspace\TabRuns;
use App\Workspace\Transfers;
use App\Workspace\Workspace;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\StoredApp;

/*
 * What a compare view leaves behind once its tab is closed or shows something else: nothing. A view that
 * went on listening would be called for every change for as long as the app is open.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();

    // No fonts are loaded here, which a view that is drawn would rightly log.
    $this->app['config']->set('logging.default', 'null');
    $this->workspace = $this->app->make(Workspace::class);
    $this->listeners = fn (): array => array_map(
        fn (string $class) => count(Closure::bind(fn () => $this->listeners, $this->app->make($class), $class === Workspace::class ? Workspace::class : TabRuns::class)()),
        [Workspace::class, ContentCompare::class, Transfers::class, Deletions::class],
    );
    $this->attach = function (string $name, object $tab): object {
        $class = $this->app->make(Sharp::class)->view("components.{$name}");
        $view = new $class()->assign(['tab' => $tab]);
        $view->attached(800, 400, 1.0);

        return $view;
    };

    // A view of each kind has been and gone, so everything else that listens is there by now, and what
    // comes on top is a view's.
    $this->app->make(Registry::class);

    foreach (['folder-view' => Session::folders('', ''), 'text-view' => Session::text('', '')] as $name => $session) {
        $this->workspace->newTab();
        ($this->attach)($name, $tab = $this->workspace->start($session));
        $this->workspace->close($tab);
    }

    $this->before = ($this->listeners)();
});

afterEach(fn () => StoredApp::end($this));

it('has a folder view listen to the workspace and to every kind of run, once', function () {
    $view = ($this->attach)('folder-view', $this->workspace->start(Session::folders('', '')));
    $view->attached(800, 400, 1.0);

    expect(($this->listeners)())->toBe(array_map(fn (int $count) => $count + 1, $this->before));
});

it('leaves nothing of a folder view when its tab is closed', function () {
    $this->workspace->newTab();
    $tab = $this->workspace->start(Session::folders('', ''));
    ($this->attach)('folder-view', $tab);

    $this->workspace->close($tab);

    expect(($this->listeners)())->toBe($this->before);
});

it('leaves nothing of a folder view when its tab goes home', function () {
    ($this->attach)('folder-view', $this->workspace->start(Session::folders('', '')));

    $this->workspace->home();

    expect(($this->listeners)())->toBe($this->before);
});

it('has a folder view listen again when its canvas comes back', function () {
    $view = ($this->attach)('folder-view', $tab = $this->workspace->start(Session::folders('', '')));
    $this->workspace->home();
    $tab->show($this->workspace->start(Session::folders('', ''))->content);

    $view->attached(800, 400, 1.0);

    expect(($this->listeners)())->toBe(array_map(fn (int $count) => $count + 1, $this->before));
});

it('leaves nothing of a text view when its tab is closed or goes home', function (string $leave) {
    $this->workspace->newTab();
    $tab = $this->workspace->start(Session::text('', ''));
    ($this->attach)('text-view', $tab);
    expect(($this->listeners)()[0])->toBe($this->before[0] + 1);

    $leave === 'close' ? $this->workspace->close($tab) : $this->workspace->home();

    expect(($this->listeners)())->toBe($this->before);
})->with(['close', 'home']);

it('leaves nothing of a view that was dropped without its tab changing', function () {
    $view = ($this->attach)('folder-view', $tab = $this->workspace->start(Session::folders('', '')));

    // What it put off for the loop's next turns is done, so the loop has nothing of it any more.
    $loop = $this->app->get('event-loop');
    $turned = false;
    $loop->at(0.01, function () use (&$turned) {
        $turned = true;
    });
    $loop->until(function () use (&$turned) {
        return $turned;
    });
    unset($view);
    gc_collect_cycles();

    $this->workspace->touch($tab);

    expect(($this->listeners)()[0])->toBe($this->before[0]);
});
