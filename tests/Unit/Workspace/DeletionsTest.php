<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Sessions\FolderSettings;
use App\Workspace\DeletionRun;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TransferApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->it = new TransferApp;
    $this->folders = $this->it->folders;
    $this->left = fn () => array_keys($this->folders->contents('left'));
    $this->right = fn () => array_keys($this->folders->contents('right'));
    $this->inTrash = fn () => array_keys($this->folders->contents('trash'));
});

afterEach(function () {
    $this->it->remove();
    StoredApp::end($this);
});

it('shows a plan, and deletes nothing until the user agrees or when they cancel', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    $this->it->deletions->ask($this->it->workspace->active);
    $counter = $this->it->deleteQuestion->asked[0];
    expect($counter->plan())->toBeNull()
        ->and($counter->offered)->toBe([Side::LEFT])
        ->and($this->it->deleteQuestion->offered)->toBe([true]);

    $this->it->settle();
    expect([$counter->plan()->files(Side::LEFT), $counter->plan()->bytes(Side::LEFT)])->toBe([1, 3]);

    $this->it->deletions->ask($this->it->workspace->active);
    expect($this->it->deleteQuestion->asked)->toHaveCount(1);

    $this->it->deleteQuestion->cancel();
    $this->it->settle();
    expect(($this->left)())->toBe(['a.txt'])
        ->and($this->it->trash->put)->toBe([])
        ->and($this->it->comparison()->runs)->toBe([]);
});

it('moves the selection to the trash, and then shows the rows as they are', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('left/b.txt', 'two');
    $this->folders->write('right/b.txt', 'two');
    $this->it->open();
    $this->it->select(Side::LEFT, 'src', 'b.txt');
    $this->it->comparison()->tree->close($this->it->row('src'));
    $run = $this->it->delete();

    expect($run)->toBeInstanceOf(DeletionRun::class)
        ->and($run->isOver())->toBeTrue()
        ->and($run->line())->toStartWith('Successfully moved 3 items to the Trash.')
        ->and(($this->left)())->toBe([])
        ->and(($this->right)())->toBe(['b.txt'])
        ->and(($this->inTrash)())->toBe(['1-src/', '1-src/a.txt', '2-b.txt'])
        ->and($this->it->workers->gigs)->toBe([])
        ->and($this->it->row('src'))->toBeNull()
        ->and($this->it->row('b.txt')->entry(Side::LEFT))->toBeNull()
        ->and($this->it->row('b.txt')->entry(Side::RIGHT))->not->toBeNull();
});

it('deletes for good when the user does not want the trash, and remembers that', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/kept.txt', 'kept');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    $run = $this->it->delete(toTrash: false);

    expect($run->line())->toStartWith('Successfully deleted 1 item.')
        ->and(($this->left)())->toBe(['kept.txt'])
        ->and(($this->inTrash)())->toBe([])
        ->and($this->it->settings->deletesToTrash())->toBeFalse();

    $this->it->select(Side::LEFT, 'kept.txt');
    $this->it->deletions->ask($this->it->workspace->active);
    expect(array_last($this->it->deleteQuestion->offered))->toBeFalse();
});

it('offers no trash where there is none, deletes for good, and forgets nothing about the choice', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->it->trash->isThere = false;
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    $run = $this->it->delete(toTrash: true);

    expect($this->it->deleteQuestion->offered)->toBe([null])
        ->and($run->line())->toStartWith('Successfully deleted 1 item.')
        ->and(($this->left)())->toBe([])
        ->and($this->it->settings->deletesToTrash())->toBeTrue();
});

it('deletes on the sides the user leaves chosen', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'one');
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    $this->it->deletions->ask($this->it->workspace->active);
    $this->it->settle();
    $counter = $this->it->deleteQuestion->asked[0];
    expect($counter->offered)->toBe([Side::LEFT, Side::RIGHT])
        ->and($counter->plan()->count)->toBe(2);

    $counter->choose(Side::LEFT, false);
    expect($counter->plan())->toBeNull();
    $this->it->settle();
    expect($counter->sides)->toBe([Side::RIGHT])
        ->and($counter->plan()->count)->toBe(1);

    $this->it->deleteQuestion->agree();
    $this->it->settle();
    expect(($this->left)())->toBe(['a.txt'])
        ->and(($this->right)())->toBe([]);
});

it('looks at the folders again before it says what goes', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'src');
    $this->folders->write('left/src/new.txt', 'came since');
    $this->it->deletions->ask($this->it->workspace->active);
    $this->it->settle();

    expect($this->it->deleteQuestion->asked[0]->plan()->files(Side::LEFT))->toBe(2);
});

it('leaves a folder with what the filters hide in it, unless the user includes that', function () {
    $this->folders->write('left/src/same.txt', 'one');
    $this->folders->write('right/src/same.txt', 'one');
    $this->folders->write('left/src/new.txt', 'two');
    $this->it->open(new FolderSettings(filters: new Filters(DisplayFilter::DIFFERENCES)));
    $this->it->select(Side::LEFT, 'src');
    $this->it->deletions->ask($this->it->workspace->active);
    $this->it->settle();
    $counter = $this->it->deleteQuestion->asked[0];
    expect($counter->plan()->hasHidden)->toBeTrue()
        ->and($counter->plan()->count)->toBe(1);

    $counter->includeHidden(true);
    $this->it->settle();
    expect($counter->plan()->count)->toBe(3);

    $counter->includeHidden(false);
    $this->it->settle();
    $this->it->deleteQuestion->agree();
    $this->it->settle();
    expect(($this->left)())->toBe(['src/', 'src/same.txt']);
});

it('tells what could not be deleted, and keeps it', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'two');
    $this->it->trash->refuses = 'This disk has no trash.';
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    $run = $this->it->delete();

    expect($run->errors())->toBe('2 errors')
        ->and($run->problems(5))->toBe(['b.txt: This disk has no trash.', 'a.txt: This disk has no trash.'])
        ->and(($this->left)())->toBe(['a.txt', 'b.txt']);
});

it('waits while files are copied, and holds other work off while it deletes', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'two');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    $this->it->workers->holds = true;
    $this->it->begin(Action::COPY, Side::RIGHT);
    $this->it->settle();
    $this->it->deletions->ask($this->it->workspace->active);
    expect($this->it->deleteQuestion->asked)->toBe([]);

    $this->it->workers->release();
    $this->it->settle();
    $this->it->select(Side::LEFT, 'b.txt');
    $this->it->deletions->ask($this->it->workspace->active);
    $this->it->settle();
    $this->it->deleteQuestion->agree(toTrash: false);
    $this->it->loop->turns();

    expect($this->it->comparison()->transfers())->toBeTrue()
        ->and($this->it->comparison()->isRunning())->toBeTrue();

    $this->it->workers->release();
    $this->it->settle();
    expect($this->it->comparison()->transfers())->toBeFalse();
});

it('stops when its tab is closed', function () {
    foreach (range(1, 6) as $number) {
        $this->folders->write("left/f{$number}.txt", 'x');
    }

    $tab = $this->it->open();
    $this->it->comparison()->selection->selectAll();
    $this->it->workers->holds = true;
    $this->it->deletions->ask($tab);
    $this->it->settle();
    $this->it->deleteQuestion->agree(toTrash: false);
    $this->it->loop->turns();
    $this->it->workspace->close($tab);
    $this->it->workers->release();
    $this->it->settle();

    expect(($this->left)())->toHaveCount(2);
});
