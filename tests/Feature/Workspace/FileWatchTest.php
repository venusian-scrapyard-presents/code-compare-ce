<?php

use App\Text\Side;
use App\Workspace\FileWatch;
use Tests\Fixtures\FileWaiter;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TurnedLoop;
use Voyager\IOPools\Waiter\Wakes\FileChange;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->texts = new OpenTexts;
    $this->questions = $this->texts->questions;
    $this->tab = $this->texts->open("a\nb\n", "a\nc\n");
    $this->text = $this->tab->content;
    $this->watch = new FileWatch($this->texts->workspace, $this->texts->check, $this->texts->loop);
    $this->paths = fn () => array_map(fn (FileChange $wake) => $wake->path, $this->watch->wakes());
    $this->bytes = fn (Side $side) => $this->text->editing->comparison->document($side)->toBytes();
});

afterEach(function () {
    $this->texts->files->remove();
    StoredApp::end($this);
});

it('watches the two files of the text comparison in the active tab, and none for another tab', function () {
    expect(($this->paths)())->toBe([$this->text->path(Side::LEFT), $this->text->path(Side::RIGHT)]);

    $home = $this->texts->workspace->newTab();
    expect(($this->paths)())->toBe([]);

    $this->texts->workspace->activate($this->tab);
    expect(($this->paths)())->toHaveCount(2);
});

it('watches no file that is not on disk', function () {
    unlink($this->text->path(Side::RIGHT));

    expect(($this->paths)())->toBe([$this->text->path(Side::LEFT)]);
});

it('asks about a file that woke the loop, on the next turn, and watches it anew', function () {
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");
    $this->questions->answers = ['Reload'];
    $this->watch->woke([new FileChange($this->text->path(Side::LEFT))]);
    expect($this->questions->asked)->toBe([]);

    // Left out once, so that the loop lets go of the file it held, and then watched again.
    expect(($this->paths)())->toBe([$this->text->path(Side::RIGHT)])
        ->and(($this->paths)())->toHaveCount(2);

    $this->texts->loop->turns(6);
    expect($this->questions->asked)->toBe(['“file.txt” has changed on disk. Read it again?'])
        ->and(($this->bytes)(Side::LEFT))->toBe("theirs\n");
});

it('asks nothing when the file that woke the loop is as it was, or was saved here', function () {
    $this->texts->type($this->tab, Side::LEFT, 'x');
    $this->texts->saver->save($this->tab, Side::LEFT);
    $this->watch->woke([new FileChange($this->text->path(Side::LEFT))]);
    $this->texts->loop->turns(6);

    expect($this->questions->asked)->toBe([]);
});

it('leaves a tab alone that is no longer the active one when the turn comes', function () {
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");
    $this->watch->woke([new FileChange($this->text->path(Side::LEFT))]);
    $this->texts->workspace->newTab();
    $this->texts->loop->turns(2);

    expect($this->questions->asked)->toBe([]);
});

it('says whether the loop can wait for a file, and joins it only then', function () {
    // The loop of the tests waits with select(), which knows nothing of files.
    expect($this->watch->connect())->toBeFalse();
});

it('has the loop woken by a changed file, and watches the file that is at the path then', function () {
    $waiter = new FileWaiter;
    $loop = TurnedLoop::make($waiter);
    expect(new FileWatch($this->texts->workspace, $this->texts->check, $loop)->connect())->toBeTrue();

    [$left, $right] = [$this->text->path(Side::LEFT), $this->text->path(Side::RIGHT)];
    $loop->turns();
    expect($waiter->log)->toBe(["watch {$left}", "watch {$right}"]);

    // As an editor saves: a new file is put where the old one was.
    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs\n");
    $this->questions->answers = ['Not Now'];
    $waiter->change($left);
    $loop->turns(4);
    expect($this->questions->asked)->toHaveCount(1)
        ->and(array_slice($waiter->log, 2))->toBe(["let go {$left}", "watch {$left}"]);

    $this->texts->writeElsewhere($this->tab, Side::LEFT, "theirs again\n");
    $this->questions->answers = ['Reload'];
    $waiter->change($left);
    $loop->turns(4);
    $this->texts->loop->turns(6);

    expect($this->questions->asked)->toHaveCount(2)
        ->and(($this->bytes)(Side::LEFT))->toBe("theirs again\n");
});
