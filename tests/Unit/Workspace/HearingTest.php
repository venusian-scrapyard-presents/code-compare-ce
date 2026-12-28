<?php

use App\Sessions\AppSettings;
use App\Sessions\Sessions;
use App\Workspace\Change;
use App\Workspace\Hearing;
use App\Workspace\Tab;
use App\Workspace\Workspace;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);

    // How many listeners the workspace still calls.
    $this->listeners = fn (): int => count((fn () => $this->listeners)->call($this->workspace));
});

afterEach(fn () => StoredApp::end($this));

it('hands on what the listener is given, with who listens before it', function () {
    $who = new class
    {
        public array $heard = [];
    };
    $hearing = new Hearing($who);
    $hearing->to($this->workspace->onChange(...), static fn (object $who, Change $change, Tab $tab) => $who->heard[] = [$change, $tab->id]);

    $this->workspace->newTab();
    $this->workspace->previous();

    expect($who->heard)->toBe([[Change::OPENED, 2], [Change::ACTIVATED, 1]]);
});

it('stops every listener at once', function () {
    $who = new class
    {
        public int $heard = 0;
    };
    $hearing = new Hearing($who);
    $hearing->to($this->workspace->onChange(...), static fn (object $who) => $who->heard++);
    $hearing->to($this->workspace->onChange(...), static fn (object $who) => $who->heard++);
    expect(($this->listeners)())->toBe(2);

    $hearing->stop();
    $this->workspace->newTab();

    expect($who->heard)->toBe(0)->and(($this->listeners)())->toBe(0);
});

it('takes its listener away by itself once who listened is gone', function () {
    $who = new stdClass;
    new Hearing($who)->to($this->workspace->onChange(...), static fn (object $who) => $who->heard = true);
    unset($who);
    expect(($this->listeners)())->toBe(1);

    $this->workspace->newTab();

    expect(($this->listeners)())->toBe(0);
});
