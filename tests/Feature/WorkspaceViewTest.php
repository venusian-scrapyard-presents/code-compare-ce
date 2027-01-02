<?php

use App\Commands\Registry;
use App\Sessions\Session;
use App\Text\Encoding;
use App\Text\Recovery\Record;
use App\Text\Recovery\RecordStore;
use App\Text\Side;
use App\Workspace\Questions;
use App\Workspace\Tab;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Mount;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\FolderFixture;
use Tests\Fixtures\StoredApp;

/*
 * The views as they describe themselves, with no window and no toolkit: what they render, and what the
 * handlers in it do.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = $this->app->make(Workspace::class);
    $this->registry = $this->app->make(Registry::class);
    $this->made = new FolderFixture;
    $this->renders = 0;

    $class = $this->app->make(Sharp::class)->view('views.home.index');
    $this->view = new $class;
    $this->view->mountedIn(new Mount(refresh: function (): void {
        $this->renders++;
        $this->view->render();
    }));
    $this->view->mounted();
    $this->view->render();

    // What each tab holds, by the tab's id.
    $this->pages = fn (): array => array_reduce(
        array_filter($this->view->render()->children()),
        fn (array $pages, Element $tab) => $pages + [$tab->keyed() => array_values(array_filter($tab->children()))[0]->keyed()],
        [],
    );
});

afterEach(function () {
    $this->made->remove();
    StoredApp::end($this);
});

/** The element with a name, in what a view renders. */
function elementNamed(Element $in, string $name): ?Element
{
    foreach (array_filter($in->children()) as $child) {
        $found = $child->named() === $name ? $child : elementNamed($child, $name);

        if (! is_null($found)) {
            return $found;
        }
    }

    return null;
}

/** Home in a tab, as a component of its own. */
function homeView(object $app, Tab $tab): Component
{
    $class = $app->make(Sharp::class)->view('components.home-view');

    return new $class()->assign(['tab' => $tab]);
}

it('opens on home in one tab, which cannot be closed', function () {
    expect(($this->pages)())->toBe([1 => 'home'])
        ->and($this->view->place())->toBe(0)
        ->and($this->view->isClosable($this->workspace->active))->toBeFalse();
});

it('shows in each tab what the tab holds', function () {
    $this->workspace->start(Session::folders('/a', '/b'));
    $this->workspace->start(Session::text('/a.txt', '/b.txt'));
    $this->registry->run('tabs.new');

    expect(($this->pages)())->toBe([1 => 'folders', 2 => 'text', 3 => 'home'])
        ->and($this->view->place())->toBe(2);

    $this->registry->run('tabs.next');
    expect($this->view->place())->toBe(0);

    $this->registry->run('tabs.home');
    expect(($this->pages)()[1])->toBe('home');
});

it('renders after each command that changes the tabs', function () {
    foreach (['tabs.new', 'tabs.next', 'tabs.previous', 'tabs.close', 'home.folder-compare', 'tabs.home'] as $times => $command) {
        $this->registry->run($command);
        expect($this->renders)->toBe($times + 1);
    }
});

it('leaves a comparison to render itself, until its mark in the strip changes', function () {
    $tab = $this->workspace->start(Session::text('/a.txt', '/b.txt'));
    $tab->content->load($editing = EditedPairs::aligned(['a|b']));
    $this->renders = 0;

    $this->workspace->touch($tab);
    expect($this->renders)->toBe(0);

    $editing->copy(Side::LEFT, [0]);
    $this->workspace->touch($tab);
    $this->workspace->touch($tab);
    expect($this->renders)->toBe(1)
        ->and($tab->isChanged())->toBeTrue();
});

it('selects, closes and reorders tabs from the strip', function () {
    $this->workspace->start(Session::folders('/a', '/b'));
    $this->workspace->newTab();
    $this->workspace->newTab();
    $strip = $this->view->render()->handlers();
    $ids = fn () => array_map(fn (Tab $tab) => $tab->id, $this->workspace->tabs);

    $strip['reorder']([3, 1, 2]);
    expect($ids())->toBe([3, 1, 2])
        ->and($this->workspace->active->id)->toBe(3);

    $strip['change'](2, 2);
    expect($this->workspace->active->id)->toBe(2)
        ->and($this->view->place())->toBe(2);

    // The one closed is not the one that is active, which stays.
    $strip['close'](1);
    expect($ids())->toBe([3, 2])
        ->and($this->workspace->active->id)->toBe(2)
        ->and($this->workspace->recent()[0]->title())->toBe('a ↔ b');

    $strip['close'](1);
    $strip['change'](0, 1);
    expect($ids())->toBe([3, 2]);
});

it('starts a comparison from a drop anywhere on home', function () {
    $tab = $this->workspace->active;
    $home = homeView($this->app, $tab)->render();
    expect($home->handlers())->toHaveKeys(['drop', 'dragEnter', 'dragLeave']);

    $home->handlers()['drop']([$this->made->folder('one'), $this->made->folder('two')], 10.0, 10.0);

    expect($tab->title())->toBe('one ↔ two')
        ->and(($this->pages)())->toBe([$tab->id => 'folders']);
});

it('lists the sessions on home by their short names, tells about the one that is clicked, and opens it on the next click', function () {
    $this->workspace->start(Session::folders($this->made->folder('one'), $this->made->folder('two')));
    $this->workspace->home();
    $this->workspace->start(Session::folders($this->made->folder('three'), $this->made->folder('four')));
    $this->workspace->home();
    $tab = $this->workspace->active;
    $view = homeView($this->app, $tab);
    $rows = $view->rows();
    expect(array_column($rows, 'title'))->toBe(['three ↔ four', 'one ↔ two'])
        ->and($view->isChosen($rows[0]->id))->toBeFalse()
        ->and($view->placesOf($rows[1]->id))->toBe($this->made->at('one')."\n".$this->made->at('two'))
        ->and(elementNamed($view->render(), 'sessions'))->not->toBeNull()
        ->and($view->shown()->title())->toBe('three ↔ four');

    elementNamed($view->render(), 'session-open-1')->handlers()['click']();
    expect($tab->kind())->toBe(TabKind::HOME)
        ->and($view->isChosen($rows[1]->id))->toBeTrue()
        ->and($view->shown()->left)->toBe($this->made->at('one'));

    elementNamed($view->render(), 'session-open-1')->handlers()['click']();
    expect($tab->kind())->toBe(TabKind::FOLDERS);
});

it('keeps where the divider of home was left', function () {
    $view = homeView($this->app, $this->workspace->active);
    expect($view->share())->toBe(0.2);

    $view->moved(0.2004);
    $view->moved(0.31);
    expect(homeView($this->app, $this->workspace->active)->share())->toBe(0.31);
});

it('shows no list and no session on a first launch', function () {
    $home = homeView($this->app, $this->workspace->active)->render();

    expect(elementNamed($home, 'sessions'))->toBeNull()
        ->and(elementNamed($home, 'no-sessions'))->not->toBeNull()
        ->and(elementNamed($home, 'summary'))->toBeNull()
        ->and(elementNamed($home, 'missing'))->toBeNull();
});

it('starts an empty comparison with its button', function (string $button, string $title) {
    elementNamed(homeView($this->app, $this->workspace->active)->render(), $button)->handlers()['click']();

    expect($this->workspace->active->title())->toBe($title);
})->with([['folder-compare', 'Folder Compare'], ['text-compare', 'Text Compare']]);

/**
 * An app that starts after one that ended with unsaved text in some files.
 *
 * @param  array<string, string>  $records  What was typed, by the name of the file.
 */
function appAfterCrash(FolderFixture $made, AnsweredQuestions $user, array $records): object
{
    $store = new RecordStore($made->at('recovery'));
    $number = 0;

    foreach ($records as $name => $typed) {
        $store->write(++$number, new Record(Side::LEFT, $made->file("old/{$name}"), $made->file("new/{$name}"), Encoding::UTF_8, false, null, null, 1_700_000_000 + $number, $typed));
    }

    $store->close();

    return StoredApp::boot(function ($app) use ($made, $user): void {
        $app['config']->set('recovery.folder', $made->at('recovery'));
        $app->registerSingleton(Questions::class, fn () => $user);
    });
}

it('offers unsaved text of the last run on home, and opens or discards it there', function () {
    StoredApp::end($this);
    $user = new AnsweredQuestions;
    $this->app = appAfterCrash($this->made, $user, ['one.txt' => 'typed', 'two.txt' => 'typed']);
    $workspace = $this->app->make(Workspace::class);
    $view = homeView($this->app, $workspace->active);
    $names = fn (): array => array_map($view->recoveredName(...), $view->recovered());
    $press = fn (string $button) => elementNamed($view->render(), $button)->handlers()['click']();

    expect($names())->toBe(['one.txt', 'two.txt'])
        ->and($view->recoveredTitle())->toContain('2 files')
        ->and($view->recoveredPlace($view->recovered()[0]))->toContain($this->made->at('old'))
        ->and($view->recoveredTime($view->recovered()[0]))->toContain('2023')
        ->and(elementNamed($view->render(), 'recovered'))->not->toBeNull();

    $user->answers = ['Discard'];
    $press('recovered-discard-0');
    expect($names())->toBe(['two.txt'])->and($view->recoveredTitle())->toContain('1 file');

    $press('recovered-open-0');
    expect($workspace->active->kind())->toBe(TabKind::TEXT)
        ->and($workspace->active->content->path(Side::LEFT))->toBe($this->made->at('old/two.txt'));

    // It is offered no more while it is open in a tab.
    expect(elementNamed(homeView($this->app, $workspace->newTab())->render(), 'recovered'))->toBeNull();
});

it('shows a few recovered texts at a time, and says how many more there are', function () {
    StoredApp::end($this);
    $this->app = appAfterCrash($this->made, new AnsweredQuestions, array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f'], 'typed'));
    $view = homeView($this->app, $this->app->make(Workspace::class)->active);

    expect($view->recovered())->toHaveCount(4)
        ->and($view->recoveredTitle())->toContain('6 files')
        ->and($view->moreRecovered())->toBe(2)
        ->and(elementNamed($view->render(), 'recovered-more'))->not->toBeNull();
});

it('tells on home of unsaved text that cannot be read', function () {
    StoredApp::end($this);
    $this->made->file('recovery/run/1-left.unsaved', 20);
    $this->app = appAfterCrash($this->made, new AnsweredQuestions, []);
    $view = homeView($this->app, $this->app->make(Workspace::class)->active);

    expect(elementNamed($view->render(), 'recovery-notice-0'))->not->toBeNull()
        ->and(elementNamed($view->render(), 'recovered'))->toBeNull()
        ->and(glob($this->made->at('recovery/aside/*')))->toHaveCount(1);
});

it('says nothing of unsaved text when none was left', function () {
    expect(elementNamed(homeView($this->app, $this->workspace->active)->render(), 'recovered'))->toBeNull();
});

it('asks for the path of a folder that is gone, and tries the one that is typed', function () {
    $this->workspace->start(Session::folders($this->made->folder('one'), $this->made->at('gone')));
    $this->workspace->home();
    $tab = $this->workspace->active;
    $view = homeView($this->app, $tab);
    elementNamed($view->render(), 'open')->handlers()['click']();
    expect(elementNamed($view->render(), 'missing'))->not->toBeNull();

    elementNamed($view->render(), 'cancel')->handlers()['click']();
    expect(elementNamed($view->render(), 'missing'))->toBeNull();

    elementNamed($view->render(), 'open')->handlers()['click']();
    elementNamed($view->render(), 'missing-path')->handlers()['change']($this->made->folder('two'));
    elementNamed($view->render(), 'retry')->handlers()['click']();
    expect($tab->title())->toBe('one ↔ two');
});
