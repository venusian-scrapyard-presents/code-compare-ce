<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Sessions\FolderSettings;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\Sessions;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->sessions = new Sessions;
});

afterEach(fn () => StoredApp::end($this));

/** @return list<string> */
function titles(Sessions $sessions, SessionKind $kind = SessionKind::FOLDERS): array
{
    return array_map(fn (Session $session) => $session->title(), $sessions->recent($kind));
}

it('uses a database in memory for this test', function () {
    expect($this->app['db']->connection()->getDatabaseName())->toBe(':memory:');
});

it('starts empty', function () {
    expect($this->sessions->recent())->toBe([]);
});

it('gives back what a session held', function () {
    $session = Session::folders('/work/old', '/work/new', new FolderSettings(filters: new Filters(DisplayFilter::SAME)))
        ->with(name: 'Release check')
        ->opened(new DateTimeImmutable('2026-12-26 10:00:00 UTC'));

    $this->sessions->remember($session);
    [$found] = new Sessions()->recent();

    expect($found)->toEqual($session)
        ->and($found->openedAt->getTimestamp())->toBe(1798279200);
});

it('lists the newest first, each kind by itself', function () {
    $this->sessions->remember(Session::folders('/a', '/b'));
    $this->sessions->remember(Session::folders('/c', '/d'));
    $this->sessions->remember(Session::text('/a.txt', '/b.txt'));

    expect(titles($this->sessions))->toBe(['c ↔ d', 'a ↔ b'])
        ->and(titles($this->sessions, SessionKind::TEXT))->toBe(['a.txt ↔ b.txt']);
});

it('updates an equal session and moves it to the top, with the newer settings', function () {
    $newer = new FolderSettings(filters: new Filters(DisplayFilter::DIFFERENCES));

    $this->sessions->remember(Session::folders('/a', '/b'));
    $this->sessions->remember(Session::folders('/c', '/d'));
    $this->sessions->remember(Session::folders('/a', '/b', $newer));

    expect(titles($this->sessions))->toBe(['a ↔ b', 'c ↔ d'])
        ->and($this->sessions->recent()[0]->settings)->toEqual($newer);
});

it('tells the same folders the other way round, and a named session, from an equal one', function () {
    $this->sessions->remember(Session::folders('/a', '/b'));
    $this->sessions->remember(Session::folders('/b', '/a'));
    $this->sessions->remember(Session::folders('/a', '/b')->with(name: 'Mine'));

    expect(titles($this->sessions))->toBe(['Mine', 'b ↔ a', 'a ↔ b']);
});

it('drops the oldest past its limit, and never a named one', function () {
    $sessions = new Sessions(limit: 2);
    $sessions->remember(Session::folders('/a', '/b')->with(name: 'Mine'));
    $sessions->remember(Session::text('/a.txt', '/b.txt'));

    foreach (['1', '2', '3'] as $name) {
        $sessions->remember(Session::folders("/{$name}", '/z'));
    }

    expect(titles($sessions))->toBe(['3 ↔ z', '2 ↔ z', 'Mine'])
        ->and(titles($sessions, SessionKind::TEXT))->toHaveCount(1);
});

it('keeps twenty by itself', function () {
    foreach (range(1, 21) as $number) {
        $this->sessions->remember(Session::folders("/{$number}", '/z'));
    }

    expect($this->sessions->recent())->toHaveCount(20)
        ->and(titles($this->sessions))->not->toContain('1 ↔ z');
});

it('remembers nothing by itself with a limit of 0', function () {
    $sessions = new Sessions(limit: 0);
    $sessions->remember(Session::folders('/a', '/b'));
    $sessions->remember(Session::folders('/a', '/b')->with(name: 'Mine'));

    expect(titles($sessions))->toBe(['Mine']);
});

it('refuses a limit below 0', function () {
    new Sessions(limit: -1);
})->throws(InvalidArgumentException::class);

it('does not remember a comparison with an empty side', function () {
    $this->sessions->remember(Session::folders('/a', ''));

    expect($this->sessions->recent())->toBe([]);
});

it('changes the settings of a remembered session where it stands', function () {
    $changed = new FolderSettings(filters: new Filters(DisplayFilter::SAME));

    $this->sessions->remember(Session::folders('/a', '/b'));
    $this->sessions->remember(Session::folders('/c', '/d'));
    $this->sessions->update(Session::folders('/a', '/b', $changed));
    $this->sessions->update(Session::folders('/not', '/there', $changed));

    expect(titles($this->sessions))->toBe(['c ↔ d', 'a ↔ b'])
        ->and($this->sessions->recent()[1]->settings)->toEqual($changed);
});

it('forgets one entry and touches nothing else', function () {
    $this->sessions->remember(Session::folders('/a', '/b'));
    $this->sessions->remember(Session::folders('/c', '/d'));
    $this->sessions->forget(Session::folders('/a', '/b'));
    $this->sessions->forget(Session::folders('/not', '/there'));

    expect(titles($this->sessions))->toBe(['c ↔ d']);
});

it('still opens a session whose stored settings are damaged', function () {
    $this->sessions->remember(Session::folders('/a', '/b'));
    $this->app['db']->connection()->table('sessions')->update(['settings' => '{"comparison":']);

    expect($this->sessions->recent()[0]->settings)->toEqual(new FolderSettings);
});
