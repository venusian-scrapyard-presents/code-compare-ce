<?php

use App\Commands\Command;
use App\Commands\Registry;
use App\Commands\TabCommands;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\Leaving;
use App\Workspace\SavedRows;
use App\Workspace\TabKind;
use App\Workspace\TextSaver;
use App\Workspace\UnsavedText;
use App\Workspace\Workspace;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $questions = new AnsweredQuestions;
    $unsaved = new UnsavedText($this->workspace, $questions, new TextSaver($this->workspace, $questions, new SavedRows($this->workspace)));
    $this->registry = new Registry($this->workspace)->add(...TabCommands::all(new Leaving($this->workspace, $questions, $unsaved)));
    $this->enabled = fn () => array_values(array_filter(
        array_map(fn (Command $command) => $command->id, $this->registry->all()),
        $this->registry->isEnabled(...),
    ));
});

afterEach(fn () => StoredApp::end($this));

it('has the specified commands and shortcuts', function () {
    $commands = array_map(fn (Command $command) => [$command->id, $command->title, $command->shortcut], $this->registry->all());

    expect($commands)->toBe([
        ['tabs.new', 'New Tab', 'Primary+T'],
        ['tabs.close', 'Close Tab', 'Primary+W'],
        ['tabs.home', 'Home', 'Primary+Shift+Home'],
        ['tabs.next', 'Next Tab', 'Primary+Shift+]'],
        ['tabs.previous', 'Previous Tab', 'Primary+Shift+['],
    ]);
});

it('enables only what would do something', function () {
    expect(($this->enabled)())->toBe(['tabs.new']);

    $this->workspace->start(Session::folders('/a', '/b'));
    expect(($this->enabled)())->toBe(['tabs.new', 'tabs.close', 'tabs.home']);

    $this->workspace->newTab();
    expect(($this->enabled)())->toBe(['tabs.new', 'tabs.close', 'tabs.next', 'tabs.previous']);
});

it('opens, goes through and closes tabs', function () {
    $first = $this->workspace->active;

    $this->registry->run('tabs.new');
    $second = $this->workspace->active;
    expect($this->workspace->tabs)->toBe([$first, $second]);

    $this->registry->run('tabs.next');
    expect($this->workspace->active)->toBe($first);

    $this->registry->run('tabs.previous');
    expect($this->workspace->active)->toBe($second);

    $this->registry->run('tabs.close');
    expect($this->workspace->tabs)->toBe([$first]);
});

it('closes a tab that is not the active one, and leaves the active one', function () {
    $first = $this->workspace->start(Session::folders('/a', '/b'));
    $second = $this->workspace->newTab();

    expect($this->registry->run('tabs.close', $first))->toBeTrue()
        ->and($this->workspace->tabs)->toBe([$second])
        ->and($this->registry->isEnabled('tabs.close', $second))->toBeFalse();
});

it('replaces the current view with home', function () {
    $this->workspace->start(Session::folders('/a', '/b'));
    $this->registry->run('tabs.home');

    expect($this->workspace->tabs)->toHaveCount(1)
        ->and($this->workspace->active->kind())->toBe(TabKind::HOME);
});
