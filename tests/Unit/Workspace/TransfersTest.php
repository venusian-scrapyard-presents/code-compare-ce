<?php

use App\Folders\ContentResult;
use App\Folders\Contents\Method;
use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Transfers\Action;
use App\Folders\Tree;
use App\Sessions\FolderSettings;
use App\Sessions\Session;
use App\Workspace\ContentAnswer;
use App\Workspace\Tab;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TransferApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->it = new TransferApp;
    $this->folders = $this->it->folders;
    $this->statuses = fn (string ...$names): array => array_map(fn (string $name) => $this->it->row($name)?->status, $names);
});

afterEach(function () {
    $this->it->remove();
    StoredApp::end($this);
});

it('shows a plan, and does nothing until the user agrees or when they cancel', function () {
    $this->folders->write('left/a.txt', 'one', 1000);
    $this->folders->write('right/a.txt', 'three', 5000);
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    $this->it->transfers->ask($this->it->workspace->active, Action::COPY, Side::RIGHT);
    $counter = $this->it->question->asked[0];
    expect($counter->plan())->toBeNull();

    $this->it->settle();
    expect([$counter->plan()->files, $counter->plan()->replaced, $counter->plan()->newer])->toBe([1, 1, 1])
        ->and([$counter->action, $counter->to])->toBe([Action::COPY, Side::RIGHT]);

    $this->it->transfers->ask($this->it->workspace->active, Action::MOVE, Side::RIGHT);
    expect($this->it->question->asked)->toHaveCount(1);

    $this->it->question->cancel();
    $this->it->settle();
    expect($this->it->workers->gigs)->toBe([])
        ->and($this->it->comparison()->runs)->toBe([])
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'three']);
});

it('looks at the folders again before it says what will be replaced', function () {
    $this->folders->write('left/src/a.txt', 'one', 1000);
    $this->it->open();
    $this->it->select(Side::LEFT, 'src');
    $this->folders->write('right/src/a.txt', 'edited since', 5000);
    $this->folders->write('left/src/b.txt', 'new since', 1000);
    $this->it->transfers->ask($this->it->workspace->active, Action::COPY, Side::RIGHT);
    $this->it->settle();
    $plan = $this->it->question->asked[0]->plan();

    expect([$plan->files, $plan->folders, $plan->replaced, $plan->newer])->toBe([2, 1, 1, 1]);
});

it('counts what is hidden once the user wants it along', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('left/src/.DS_Store', 'x');
    $this->it->open();
    $this->it->select(Side::LEFT, 'src');
    $this->it->transfers->ask($this->it->workspace->active, Action::COPY, Side::RIGHT);
    $this->it->settle();
    $counter = $this->it->question->asked[0];
    expect([$counter->plan()->files, $counter->plan()->hasHidden])->toBe([1, true]);

    $counter->includeHidden(true);
    expect($counter->plan())->toBeNull();
    $this->it->settle();
    $this->it->question->agree();
    $this->it->settle();
    expect(array_keys($this->folders->contents('right')))->toBe(['src/', 'src/.DS_Store', 'src/a.txt']);
});

it('copies, and the rows are the same then and still selected', function () {
    $this->folders->write('left/src/deep/a.txt', 'one');
    $this->folders->write('left/src/b.txt', 'one', 1000);
    $this->folders->write('right/src/b.txt', 'two', 9000);
    $this->folders->write('left/c.txt', 'left');
    $this->it->open();
    $this->it->select(Side::LEFT, 'src/deep', 'src/deep/a.txt', 'src/b.txt', 'c.txt');
    expect(($this->statuses)('src/deep/a.txt', 'src/b.txt', 'c.txt'))->toBe([Status::LEFT_ORPHAN, Status::RIGHT_NEWER, Status::LEFT_ORPHAN]);

    $run = $this->it->carryOut(Action::COPY, Side::RIGHT);

    expect($run->line())->toStartWith('Successfully copied 4 items. Completed in 0.')
        ->and($run->name())->toBe('Copy to Right')
        ->and($this->folders->contents('right'))->toBe($this->folders->contents('left'))
        ->and(($this->statuses)('src/deep/a.txt', 'src/b.txt', 'c.txt'))->toBe([Status::SAME, Status::SAME, Status::SAME])
        ->and($this->it->row('src/deep/a.txt')->contentResult)->toBe(ContentResult::BINARY_SAME)
        ->and($this->it->selected())->toBe(['c.txt', 'src/b.txt', 'src/deep', 'src/deep/a.txt'])
        ->and(MemoryFolders::shown($this->it->comparison()->tree))->toBe(['src', '  deep', '    a.txt', '  b.txt', 'c.txt']);
});

it('takes back a difference that was found in files of the same size and time', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'two');
    $this->it->open();
    $this->it->comparison()->tree->record($this->it->row('a.txt'), ContentResult::BINARY_DIFFERENT);
    $this->it->select(Side::RIGHT, 'a.txt');
    $this->it->carryOut(Action::COPY, Side::LEFT);

    expect(($this->statuses)('a.txt'))->toBe([Status::SAME])
        ->and($this->it->row('a.txt')->contentResult)->toBe(ContentResult::BINARY_SAME)
        ->and($this->folders->contents('left'))->toBe(['a.txt' => 'two']);
});

it('moves, and the rows are on the other side then, open and selected as before', function () {
    $this->folders->write('left/src/deep/a.txt', 'one');
    $this->folders->write('left/b.txt', 'one');
    $this->folders->write('right/b.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'src', 'src/deep/a.txt', 'b.txt');
    $run = $this->it->carryOut(Action::MOVE, Side::RIGHT);

    expect($run->line())->toStartWith('Successfully moved 4 items.')
        ->and($this->folders->contents('left'))->toBe([])
        ->and(($this->statuses)('src/deep/a.txt', 'b.txt'))->toBe([Status::RIGHT_ORPHAN, Status::RIGHT_ORPHAN])
        ->and($this->it->selected())->toBe(['b.txt', 'src', 'src/deep/a.txt'])
        ->and(MemoryFolders::shown($this->it->comparison()->tree))->toBe(['src', '  deep', '    a.txt', 'b.txt']);
});

it('leaves no row selected that a filter hides then', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'one');
    $this->it->open(new FolderSettings(filters: new Filters(DisplayFilter::DIFFERENCES)));
    $this->it->select(Side::LEFT, 'a.txt');
    $this->it->carryOut(Action::COPY, Side::RIGHT);

    expect(MemoryFolders::shown($this->it->comparison()->tree))->toBe(['b.txt'])
        ->and($this->it->selected())->toBe([]);
});

it('says what could not be done and why, and looks at those rows too', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/build', 'a file');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt', 'build');
    $this->it->transfers->ask($this->it->workspace->active, Action::COPY, Side::RIGHT);
    $this->it->settle();
    $this->folders->folder('right/build');
    $this->it->question->agree();
    $this->it->settle();
    $run = $this->it->comparison()->runs[0];

    expect($run->line())->toStartWith('Copied 1 of 2 items. 1 could not be copied. Completed in ')
        ->and($run->errors())->toBe('1 error')
        ->and($run->problems(12))->toBe(['build: There is a folder of this name on the other side.'])
        ->and(($this->statuses)('a.txt'))->toBe([Status::SAME])
        ->and($this->it->comparison()->tree->visibleCount())->toBe(3);
});

it('marks what is being copied, tells its progress, and is one at a time', function () {
    foreach (range(1, 6) as $number) {
        $this->folders->write("left/{$number}.txt", 'x');
    }

    $told = [];
    $this->it->transfers->onProgress(function (Tab $tab) use (&$told) {
        $told[] = $tab->content->runs[0]->remaining();
    });
    $this->it->open();
    $this->it->comparison()->selection->selectAll();
    $this->it->workers->holds = true;
    $this->it->begin(Action::COPY, Side::RIGHT);
    $this->it->settle();
    $folders = $this->it->comparison();

    expect($folders->transfers())->toBeTrue()
        ->and($folders->comparesContents())->toBeFalse()
        ->and($folders->isWorking())->toBeTrue()
        ->and([$folders->isWorkingOn($this->it->row('1.txt')), $folders->isWorkingOn($this->it->row('6.txt'))])->toBe([true, false])
        ->and([$folders->runs[0]->line(), $folders->runs[0]->remaining(), $folders->runs[0]->fraction()])->toBe(['Copying 1.txt', '6 remaining', 0.0]);

    $this->it->transfers->ask($this->it->workspace->active, Action::COPY, Side::RIGHT);
    expect($this->it->question->asked)->toHaveCount(1);

    $folders->stop();
    $this->it->settle();
    expect($folders->runs[0]->line())->toBe('Stopping after 1.txt…')->and($folders->transfers())->toBeTrue();

    $this->it->workers->release();
    $this->it->settle();
    expect($folders->runs[0]->line())->toMatch('/^Stopped after \d+\.\d\d seconds\. Copied 4 of 6 items\.$/')
        ->and($folders->isWorking())->toBeFalse()
        ->and($this->folders->contents('right'))->toHaveCount(4)
        ->and($told)->toContain('6 remaining', '2 remaining');
});

it('begins nothing while contents are compared', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'two');
    $tab = $this->it->open();
    $this->it->comparison()->selection->selectAll();
    $this->it->workers->holds = true;
    $this->it->contents->start($tab, new ContentAnswer(Method::BINARY));
    $this->it->transfers->ask($tab, Action::COPY, Side::RIGHT);

    expect($this->it->question->asked)->toBe([]);
});

it('stops when its tab closes or shows something else, and finishes what was begun', function (Closure $leave) {
    foreach (range(1, 6) as $number) {
        $this->folders->write("left/{$number}.txt", 'x');
    }

    $tab = $this->it->open();
    $folders = $this->it->comparison();
    $folders->selection->selectAll();
    $this->it->workers->holds = true;
    $this->it->begin(Action::COPY, Side::RIGHT);
    $this->it->settle();
    $leave($this->it, $tab);
    $this->it->workers->release();
    $this->it->settle();

    expect($folders->runs[0]->isOver())->toBeTrue()
        ->and($this->it->workers->gigs)->toHaveCount(4)
        ->and($this->folders->contents('right'))->toHaveCount(4)
        ->and($this->folders->contents('right'))->each->toBe('x');
})->with([
    'closed' => fn (TransferApp $it, Tab $tab) => $it->workspace->close($tab),
    'home' => fn (TransferApp $it) => $it->workspace->home(),
    'other folders' => fn (TransferApp $it, Tab $tab) => $it->workspace->changeSession($tab, Session::folders($it->folders->at('left'), $it->folders->at('other'))),
]);

it('refuses two folders that are the same or inside each other', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->link('alias', 'left/src');
    $tab = $this->it->workspace->start(Session::folders($this->folders->at('left'), $this->folders->at('alias')));
    $tab->content->load($this->folders->readOn(new Tree($this->folders->at('left'), $this->folders->at('alias'))));
    $tab->content->selection->selectAll();
    $this->it->transfers->ask($tab, Action::MOVE, Side::RIGHT);

    expect($this->it->question->asked)->toBe([])
        ->and($tab->content->notice)->toBe('Nothing can be copied or moved here: the two folders are the same, or one is inside the other.');
});

it('reads a folder once more that was being read while files were put into it', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('right/src/b.txt', 'two');
    $tab = $this->it->open();
    $this->it->select(Side::LEFT, 'src/a.txt');
    $this->it->workers->holds = true;
    $this->it->begin(Action::COPY, Side::RIGHT);
    $this->it->settle();

    // The folder is listed before the file is there, and that listing arrives after it.
    $listing = $this->it->readers;
    $this->it->comparison()->tree->refresh([$this->it->row('src')]);
    $stale = $this->it->comparison()->tree->nextReads();
    $listings = array_map(fn (Side $side) => App\Folders\Listing::read($stale[0]->path($side)), Side::cases());
    $this->it->workers->release();
    $this->it->settle();
    array_map(fn (Side $side) => $this->it->comparison()->tree->arrive($stale[0], $side, $listings[$side->value]), Side::cases());
    $this->it->workspace->touch($tab);
    $this->it->settle();

    expect(($this->statuses)('src/a.txt'))->toBe([Status::SAME])
        ->and($listing->gigs)->not->toBe([]);
});

it('copies what the comparison can do something with after a worker has died', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->it->open();
    $this->it->select(Side::LEFT, 'a.txt');
    $this->it->workers->isBroken = true;
    $run = $this->it->carryOut(Action::MOVE, Side::RIGHT);

    expect($run->line())->toStartWith('Moved 0 of 1 item. 1 could not be moved.')
        ->and($run->problems(1))->toBe(['a.txt: The moving broke off. The worker died.'])
        ->and(($this->statuses)('a.txt'))->toBe([Status::LEFT_ORPHAN])
        ->and($this->folders->contents('left'))->toBe(['a.txt' => 'one']);
});
