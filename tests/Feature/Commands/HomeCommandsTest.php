<?php

use App\Commands\Command;
use App\Commands\HomeCommands;
use App\Commands\Registry;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Tests\Fixtures\FolderFixture;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace($this->sessions = new Sessions, new AppSettings);
    $this->registry = new Registry($this->workspace)->add(...HomeCommands::all());
    $this->made = new FolderFixture;
    $this->enabled = fn () => array_values(array_filter(
        array_map(fn (Command $command) => $command->id, $this->registry->all()),
        $this->registry->isEnabled(...),
    ));
});

afterEach(function () {
    $this->made->remove();
    StoredApp::end($this);
});

it('acts on a session only when there is one, and none is asked about', function () {
    expect(($this->enabled)())->toBe(['home.folder-compare', 'home.text-compare']);

    $this->workspace->start(Session::folders($this->made->folder('a'), $this->made->at('gone')));
    expect(($this->enabled)())->toBe([]);

    $this->workspace->home();
    expect(($this->enabled)())->toBe(['home.folder-compare', 'home.text-compare', 'home.open-session', 'home.next-session', 'home.previous-session', 'home.forget-session']);

    $this->registry->run('home.open-session');
    expect($this->workspace->active->content->missing->path())->toBe($this->made->at('gone'))
        ->and(($this->enabled)())->toBe(['home.folder-compare', 'home.text-compare']);
});

it('opens the session home tells about', function () {
    $this->sessions->remember(Session::folders($this->made->folder('a'), $this->made->folder('b')));
    $this->registry->run('home.open-session');

    expect($this->workspace->active->title())->toBe('a ↔ b');
});

it('takes it off the list', function () {
    $this->sessions->remember(Session::folders('/a', '/b'));
    $this->registry->run('home.forget-session');

    expect($this->workspace->recent())->toBe([])
        ->and($this->sessions->recent())->toBe([]);
});

it('starts a comparison with nothing in it', function () {
    $this->registry->run('home.folder-compare');

    expect($this->workspace->active->kind())->toBe(TabKind::FOLDERS)
        ->and($this->workspace->active->content->session->isComplete())->toBeFalse();
});

it('starts a text comparison with nothing in it, whose files are chosen there', function () {
    $this->registry->run('home.text-compare');
    $text = $this->workspace->active->content;

    expect($this->workspace->active->kind())->toBe(TabKind::TEXT)
        ->and($text->session->hasSide())->toBeFalse()
        ->and($text->isBusy())->toBeFalse()
        ->and($this->workspace->recent())->toBe([]);
});

it('goes through the list with the arrows', function () {
    $this->sessions->remember(Session::folders('/a', '/b'));
    $this->sessions->remember(Session::folders('/c', '/d'));
    [$first, $second] = $this->workspace->recent();

    expect($this->registry->get('home.next-session')->shortcut)->toBe('Down')
        ->and($this->registry->get('home.previous-session')->shortcut)->toBe('Up');

    $this->registry->run('home.next-session');
    $this->registry->run('home.next-session');
    expect($this->workspace->homePage()->chosen)->toBe($second->key());

    $this->registry->run('home.previous-session');
    expect($this->workspace->homePage()->chosen)->toBe($first->key());
});
