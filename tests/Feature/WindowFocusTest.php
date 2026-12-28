<?php

use App\Folders\Side;
use App\Folders\Status;
use App\Sessions\Session;
use App\Workspace\FolderReader;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Windows\WindowFocused;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TwoFolders;

/*
 * What the app does when its window comes back to the front, on real folders and the app's own workers, with
 * no window.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = $this->app->make(Workspace::class);
    $this->loop = $this->app->get('event-loop');
    $this->folders = new TwoFolders;
    $this->folders->write('left/src/a.txt', 'same');
    $this->folders->write('right/src/a.txt', 'same');
    $this->folders->write('left/b.txt', 'same');
    $this->folders->write('right/b.txt', 'same');

    $this->until = function (Closure $condition): void {
        $giveUp = $this->loop->at(60, fn () => throw new RuntimeException('It did not come to that.'));
        $this->loop->until($condition);
        $giveUp->cancel();
    };
    $this->tab = $this->workspace->start(Session::folders($this->folders->at('left'), $this->folders->at('right')));
    $this->app->make(FolderReader::class)->follow($this->tab);
    ($this->until)(fn () => ! $this->tab->content->tree->isReading());
    $this->row = fn (string $name) => MemoryFolders::row($this->tab->content->tree, $name);
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    $this->folders->remove();
    StoredApp::end($this);
});

it('reads the folders of the active comparison again, the closed ones too', function () {
    expect(($this->row)('src')->isOpen)->toBeFalse()
        ->and(($this->row)('b.txt')->status)->toBe(Status::SAME);

    $this->folders->write('left/src/a.txt', 'changed by another program', 2_000_000);
    $this->folders->write('left/b.txt', 'and this one', 2_000_000);
    $this->folders->write('right/new.txt', 'made meanwhile');
    $this->app['signals']->dispatch(new WindowFocused('main'));
    ($this->until)(fn () => ! $this->tab->content->tree->isReading() && ! is_null(($this->row)('new.txt')));

    expect(($this->row)('b.txt')->status)->toBe(Status::LEFT_NEWER)
        ->and(($this->row)('src/a.txt')->status)->toBe(Status::LEFT_NEWER)
        ->and(($this->row)('new.txt')->entry(Side::RIGHT))->not->toBeNull();
});

it('leaves the folders alone for another window, and while they are being read', function () {
    $this->folders->write('right/new.txt', 'made meanwhile');
    $this->app['signals']->dispatch(new WindowFocused('settings'));
    expect($this->tab->content->tree->isReading())->toBeFalse()
        ->and($this->tab->content->lookAgain())->toBeTrue()
        ->and($this->tab->content->lookAgain())->toBeFalse();
});
