<?php

use App\Sessions\Session;
use App\Text\Recovery\RecordStore;
use App\Text\Side;
use App\Workspace\RecordKeeper;
use App\Workspace\Recovery;
use App\Workspace\Tab;
use App\Workspace\TextWork;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

/*
 * A run of the app types into files and ends without a word. The next one starts on the same folder.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->folder = null;
    $this->texts = new OpenTexts;
    $this->folder = $this->texts->files->at('recovery');

    $first = new OpenTexts;
    $this->path = fn (string $name): string => $this->texts->files->at($name);
    $this->texts->files->folder('left');
    $this->texts->files->folder('right');
    $keeper = new RecordKeeper($first->workspace, $first->loop, new RecordStore($this->folder), 0.0);

    $this->lose = function (string $name, Side ...$sides) use (&$first): void {
        $tab = $first->read($first->workspace->start(Session::text(
            $this->texts->files->write("a\nb\n", "left/{$name}"),
            $this->texts->files->write("a\nc\n", "right/{$name}"),
        )));
        array_map(fn (Side $side) => $first->type($tab, $side, 'mine '), $sides);
        $first->loop->turns();
    };
    $this->end = function () use (&$first, &$keeper): void {
        $first->files->remove();
        [$first, $keeper] = [null, null];
        gc_collect_cycles();
    };
    $this->start = function (): Recovery {
        ($this->end)();
        $store = new RecordStore($this->folder);
        $this->keeper = new RecordKeeper($this->texts->workspace, $this->texts->loop, $store, 0.0);
        $this->recovery = new Recovery($this->texts->workspace, $this->texts->questions, $store, $this->keeper);
        $this->recovery->start();

        return $this->recovery;
    };
    $this->files = fn (): array => glob("{$this->folder}/*/*.unsaved");
    $this->open = function (int $offer = 0): Tab {
        $this->recovery->open($this->recovery->offers()[$offer]);

        return $this->texts->read($this->texts->workspace->active);
    };
});

afterEach(function () {
    $this->texts->files->remove();
    StoredApp::end($this);
});

it('offers nothing when nothing was left', function () {
    ($this->start)();

    expect($this->recovery->offers())->toBe([])->and($this->recovery->notices())->toBe([]);
});

it('offers each comparison once, and opens it with the text of both sides unsaved', function () {
    ($this->lose)('one.txt', Side::LEFT, Side::RIGHT);
    ($this->lose)('two.txt', Side::RIGHT);
    ($this->start)();
    expect($this->recovery->offers())->toHaveCount(2)
        ->and($this->recovery->offers()[0]->path(Side::LEFT))->toBe(($this->path)('left/one.txt'));

    $tab = ($this->open)();
    $editing = $tab->content->editing;
    expect($editing->unsavedSides())->toBe(Side::cases())
        ->and($editing->comparison->left->toBytes())->toBe("mine a\nb\n")
        ->and($tab->isChanged())->toBeTrue()
        ->and($tab->content->notice)->toContain('not saved')
        ->and(file_get_contents(($this->path)('left/one.txt')))->toBe("a\nb\n")
        ->and($this->recovery->offers())->toHaveCount(1)
        ->and($this->recovery->offers()[0]->path(Side::LEFT))->toBe(($this->path)('left/two.txt'));
});

it('keeps the record of an opened text until that is saved', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    $tab = ($this->open)();
    $this->texts->loop->turns(4);
    expect(($this->files)())->toHaveCount(1);

    $this->texts->saver->save($tab, Side::LEFT);
    expect(($this->files)())->toBe([])
        ->and(file_get_contents(($this->path)('left/one.txt')))->toBe("mine a\nb\n")
        ->and($tab->isChanged())->toBeFalse();
});

it('offers an opened text again when the app ends a second time', function () {
    ($this->lose)('one.txt', Side::LEFT, Side::RIGHT);
    ($this->start)();
    $tab = ($this->open)();
    $this->texts->type($tab, Side::LEFT, 'more ');
    $this->texts->loop->turns();
    $this->keeper->stop();

    $found = new RecordStore($this->folder)->abandoned()->comparisons;
    expect($found)->toHaveCount(1)
        ->and($found[0]->record(Side::LEFT)->text)->toBe("more mine a\nb\n")
        ->and($found[0]->record(Side::RIGHT)->text)->toBe("mine a\nc\n");
});

it('offers a text again whose tab closes before it is there', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    $this->recovery->open($this->recovery->offers()[0]);
    expect($this->recovery->offers())->toBe([]);

    $this->texts->workspace->close($this->texts->workspace->active);
    $this->texts->loop->turns(4);
    expect($this->recovery->offers())->toHaveCount(1)->and(($this->files)())->toHaveCount(1);
});

it('keeps the record when a worker fails, and tries again when the files are read again', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    $this->texts->pool->isBroken = true;
    $tab = ($this->open)();
    expect($tab->content->editing)->toBeNull()
        ->and($tab->content->notice)->toContain('could not be compared')
        ->and(($this->files)())->toHaveCount(1);

    $this->texts->pool->isBroken = false;
    $tab->content->ask(TextWork::READ);
    $this->texts->workspace->touch($tab);
    $this->texts->loop->turns(4);
    expect($tab->content->editing->comparison->left->toBytes())->toBe("mine a\nb\n")
        ->and($tab->isChanged())->toBeTrue();
});

it('says at once that the file has changed on disk, and a save asks', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    file_put_contents(($this->path)('left/one.txt'), "theirs\n");
    touch(($this->path)('left/one.txt'), time() + 50);
    $tab = ($this->open)();
    expect($tab->content->notice)->toContain('changed on disk');

    $this->texts->questions->answers = ['Cancel'];
    $this->texts->saver->save($tab, Side::LEFT);
    expect($this->texts->questions->asked)->toBe(['Replace “one.txt”?'])
        ->and(file_get_contents(($this->path)('left/one.txt')))->toBe("theirs\n")
        ->and(($this->files)())->toHaveCount(1);
});

it('drops the record without a question when the file holds the text already', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    file_put_contents(($this->path)('left/one.txt'), "mine a\nb\n");
    $tab = ($this->open)();

    expect($tab->isChanged())->toBeFalse()->and(($this->files)())->toBe([]);
});

it('discards a text only when the user says so twice', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    $this->texts->questions->answers = ['Cancel'];
    $this->recovery->discard($this->recovery->offers()[0]);
    expect($this->recovery->offers())->toHaveCount(1)
        ->and(($this->files)())->toHaveCount(1)
        ->and($this->texts->questions->questions[0]->answers[0])->toBe('Cancel');

    $this->texts->questions->answers = ['Discard'];
    $this->recovery->discard($this->recovery->offers()[0]);
    expect($this->recovery->offers())->toBe([])
        ->and(($this->files)())->toBe([])
        ->and(file_get_contents(($this->path)('left/one.txt')))->toBe("a\nb\n");
});

it('opens in home, or beside a comparison that is active', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->lose)('two.txt', Side::LEFT);
    ($this->start)();
    $home = $this->texts->workspace->active;
    expect(($this->open)())->toBe($home)
        ->and(($this->open)())->not->toBe($home)
        ->and($this->texts->workspace->tabs)->toHaveCount(2);
});

it('takes the place of the same files that are open with nothing unsaved', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    $open = $this->texts->read($this->texts->workspace->start(Session::text(($this->path)('left/one.txt'), ($this->path)('right/one.txt'))));
    $this->texts->workspace->newTab();

    expect(($this->open)())->toBe($open)
        ->and($open->content->editing->comparison->left->toBytes())->toBe("mine a\nb\n");
});

it('does not open beside the same files that have other unsaved text', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    $open = $this->texts->read($this->texts->workspace->start(Session::text(($this->path)('left/one.txt'), ($this->path)('right/one.txt'))));
    $this->texts->type($open, Side::RIGHT, 'other ');
    $this->texts->workspace->newTab();
    $this->recovery->open($this->recovery->offers()[0]);

    expect($this->texts->workspace->active)->toBe($open)
        ->and($open->content->notice)->toContain('Save or close')
        ->and($open->content->editing->comparison->left->toBytes())->toBe("a\nb\n")
        ->and($this->recovery->offers())->toHaveCount(1);
});

it('is found by the row of its file, which then follows its saves', function () {
    ($this->lose)('one.txt', Side::RIGHT);
    ($this->start)();
    $tab = ($this->open)();
    $folders = $this->texts->workspace->start(Session::folders(($this->path)('left'), ($this->path)('right')));
    $this->texts->folders->follow($folders);
    $this->texts->loop->turns(6);
    $row = $folders->content->tree->visible(0, 1)[0];

    expect($this->texts->workspace->openRow($folders, $row))->toBe($tab)
        ->and($this->texts->workspace->rowOf($tab))->toBe($row);
});

it('opens a text whose other file is gone, and keeps the place of that when the first is changed', function () {
    ($this->lose)('one.txt', Side::LEFT);
    ($this->start)();
    unlink(($this->path)('right/one.txt'));
    $tab = ($this->open)();
    expect($tab->content->editing->comparison->left->toBytes())->toBe("mine a\nb\n")
        ->and($tab->content->notice)->toContain('There is no file “one.txt”');

    $other = $this->texts->files->write("other\n", 'left/other.txt');
    $this->texts->workspace->changeSession($tab, Session::text($other, ($this->path)('right/one.txt')));
    $this->texts->loop->turns(4);
    expect($tab->content->error(Side::RIGHT))->toBeNull()
        ->and($tab->content->editing->path(Side::RIGHT))->toBe(($this->path)('right/one.txt'))
        ->and($tab->content->editing->isReadOnly(Side::RIGHT))->toBeFalse();
});

it('tells of a record that cannot be read, and where it is kept', function () {
    ($this->lose)('one.txt', Side::LEFT);
    file_put_contents(($this->files)()[0], 'broken');
    ($this->start)();

    expect($this->recovery->offers())->toBe([])
        ->and($this->recovery->notices())->toHaveCount(1)
        ->and($this->recovery->notices()[0])->toContain("{$this->folder}/aside");
});

it('tells when the folder itself cannot be looked through', function () {
    ($this->lose)('one.txt', Side::LEFT);
    unlink("{$this->folder}/.lock");
    mkdir("{$this->folder}/.lock");
    ($this->start)();

    expect($this->recovery->notices())->toHaveCount(1)
        ->and($this->recovery->notices()[0])->toContain($this->folder)
        ->and($this->recovery->offers())->toBe([])
        ->and(($this->files)())->toHaveCount(1);
});
