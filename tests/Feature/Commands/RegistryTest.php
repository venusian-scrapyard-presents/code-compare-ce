<?php

use App\Commands\Command;
use App\Commands\Group;
use App\Commands\Registry;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\Tab;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->registry = new Registry($this->workspace);
    $this->ran = [];

    $this->command = fn (string $id, mixed ...$with) => new Command(...[
        'id' => $id,
        'title' => ucfirst($id),
        'group' => Group::FILE,
        'run' => function (Workspace $workspace) use ($id) {
            $this->ran[] = [$id, $workspace];
        },
        ...$with,
    ]);
});

afterEach(fn () => StoredApp::end($this));

it('runs a command by its id alone, on the workspace', function () {
    $this->registry->add(($this->command)('one'), ($this->command)('two'));

    expect($this->registry->run('two'))->toBeTrue()
        ->and($this->ran)->toBe([['two', $this->workspace]]);
});

it('gives a command by its id and lists them in the order they were added', function () {
    $this->registry->add($one = ($this->command)('one'), $two = ($this->command)('two'));

    expect($this->registry->get('one'))->toBe($one)
        ->and($this->registry->has('two'))->toBeTrue()
        ->and($this->registry->has('three'))->toBeFalse()
        ->and($this->registry->all())->toBe([$one, $two]);
});

it('refuses an id it does not know, and one it has already', function () {
    $this->registry->add(($this->command)('one'));

    expect(fn () => $this->registry->run('three'))->toThrow(InvalidArgumentException::class, '[three]')
        ->and(fn () => $this->registry->isEnabled('three'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->registry->add(($this->command)('one')))->toThrow(InvalidArgumentException::class, '[one]');
});

it('asks a command each time whether it is enabled, and does not run it when it is not', function () {
    $this->registry->add(($this->command)('one', enabled: fn (Workspace $workspace) => count($workspace->tabs) > 1));

    expect($this->registry->isEnabled('one'))->toBeFalse()
        ->and($this->registry->run('one'))->toBeFalse()
        ->and($this->ran)->toBe([]);

    $this->workspace->newTab();

    expect($this->registry->isEnabled('one'))->toBeTrue()
        ->and($this->registry->run('one'))->toBeTrue();
});

it('enables a command for one kind of tab only while such a tab is active', function () {
    $this->registry->add(($this->command)('one', tab: TabKind::FOLDERS, enabled: fn (Workspace $workspace) => $workspace->active->content->session->left === '/a'));

    expect($this->registry->isEnabled('one'))->toBeFalse();

    $this->workspace->start(Session::folders('/a', '/b'));

    expect($this->registry->isEnabled('one'))->toBeTrue();
});

it('runs a command on another tab when the command works on any, and on that tab\'s kind', function () {
    $folders = $this->workspace->start(Session::folders('/a', '/b'));
    $this->workspace->newTab();
    $this->registry->add(($this->command)('any', onAnyTab: true, tab: TabKind::FOLDERS, run: function (Workspace $workspace, Tab $tab) {
        $this->ran[] = $tab;
    }), ($this->command)('active'));

    expect($this->registry->run('any'))->toBeFalse()
        ->and($this->registry->run('any', $folders))->toBeTrue()
        ->and($this->ran)->toBe([$folders])
        ->and($this->registry->run('active', $this->workspace->active))->toBeTrue()
        ->and(fn () => $this->registry->run('active', $folders))->toThrow(InvalidArgumentException::class, '[active]');
});

it('lists the commands of a group that belong to the active tab', function () {
    $this->registry->add(
        $everywhere = ($this->command)('everywhere'),
        $folders = ($this->command)('folders', tab: TabKind::FOLDERS),
        $text = ($this->command)('text', tab: TabKind::TEXT),
        ($this->command)('window', group: Group::WINDOW),
    );

    expect($this->registry->inGroup(Group::FILE))->toBe([$everywhere]);

    $this->workspace->start(Session::folders('/a', '/b'));
    expect($this->registry->inGroup(Group::FILE))->toBe([$everywhere, $folders]);

    $this->workspace->start(Session::text('/a', '/b'));
    expect($this->registry->inGroup(Group::FILE))->toBe([$everywhere, $text]);
});
