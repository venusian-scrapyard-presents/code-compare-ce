<?php

use App\Folders\Runs\Progress;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\TemporaryName;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Plan;
use App\Folders\Transfers\Run;
use App\Folders\Runs\Stage;
use App\Folders\Transfers\Summary;
use App\Folders\Transfers\Task;
use App\Folders\Tree;
use App\Gigs\RemoveEmptyFolders;
use App\Gigs\TransferItem;
use Tests\Fixtures\GigPool;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\TurnedLoop;
use Tests\Fixtures\TwoFolders;

beforeEach(function () {
    $this->folders = new TwoFolders;
    $this->loop = TurnedLoop::make();
    $this->pool = new GigPool($this->loop);
    $this->told = [];
    $this->ended = [];

    // A run over what is selected on the left, or over everything there.
    $this->run = function (Action $action = Action::COPY, array $rows = [], int $atOnce = 4, ?Tree $tree = null): Run {
        $tree ??= $this->folders->tree();
        $tree->read($tree->root->children);
        $this->folders->readOn($tree);
        $tree->openAll();
        $selection = new Selection($tree);
        $rows === [] ? $selection->selectAll() : array_map(fn (string $row) => $selection->toggle(MemoryFolders::row($tree, $row), Side::LEFT), $rows);
        $plan = new Plan($tree, $selection, $action, Side::RIGHT);
        $plan->advance(PHP_INT_MAX);

        return new Run(
            $plan, $this->pool, $this->loop,
            fn (Task $task) => new TransferItem($task),
            fn (string $base, array $folders) => new RemoveEmptyFolders($base, $folders),
            $atOnce, batchEvery: 0.0,
        )->onChange(function (array $rows, Progress $progress) {
            $this->told[] = $progress;
        })->onEnd(function (Summary $summary) {
            $this->ended[] = $summary;
        });
    };
    $this->finish = function (Run $run): Summary {
        $run->start();

        for ($turns = 0; $this->ended === [] && $turns < 5000; $turns++) {
            $this->loop->turns(1);
        }

        return $this->ended[0];
    };
});

afterEach(fn () => $this->folders->remove());

it('copies a selection with its folders, and tells how far it is', function () {
    $this->folders->write('left/src/deep/a.txt', 'one');
    $this->folders->write('left/src/b.txt', 'two');
    $this->folders->folder('left/empty');
    $this->folders->write('right/src/b.txt', 'old one');
    $summary = ($this->finish)($run = ($this->run)());
    $fractions = array_map(fn (Progress $progress) => $progress->fraction(), $this->told);
    $sorted = $fractions;
    sort($sorted);

    expect($this->folders->contents('right'))->toBe($this->folders->contents('left'))
        ->and([$summary->done, $summary->failed, $summary->total, $summary->wasStopped])->toBe([5, 0, 5, false])
        ->and($run->stage)->toBe(Stage::OVER)
        ->and($fractions)->toBe($sorted)
        ->and(array_last($fractions))->toBe(1.0)
        ->and($this->ended)->toHaveCount(1);
});

it('has so many under way at a time, and knows which', function () {
    foreach (range(1, 6) as $number) {
        $this->folders->write("left/{$number}.txt", 'x');
    }

    $this->pool->holds = true;
    $run = ($this->run)(atOnce: 2);
    $run->start();
    $this->loop->turns();
    $busy = array_filter($run->plan->tree->root->children, fn (Row $row) => $run->isWorkingOn($row));

    expect($this->pool->gigs)->toHaveCount(2)
        ->and(array_map(fn (Row $row) => $row->name(), array_values($busy)))->toBe(['1.txt', '2.txt'])
        ->and([$run->progress()->current, $run->progress()->remaining()])->toBe(['1.txt', 6]);

    $this->pool->release(1);
    $this->loop->turns();
    expect($this->pool->gigs)->toHaveCount(3)
        ->and([$run->progress()->current, $run->progress()->remaining()])->toBe(['2.txt', 5]);
});

it('goes on after an error, counts it and keeps the reason', function () {
    $this->folders->write('left/build', 'a file');
    $this->folders->folder('right/build');
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/z.txt', 'one');
    $summary = ($this->finish)($run = ($this->run)());

    expect([$summary->done, $summary->failed, $summary->total])->toBe([2, 1, 3])
        ->and($run->failures())->toBe(['build' => 'There is a folder of this name on the other side.'])
        ->and($run->progress()->errors)->toBe(1)
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'one', 'build/' => '/', 'z.txt' => 'one']);
});

it('hands no worker what is known not to work', function () {
    if (posix_geteuid() === 0) {
        expect($this->pool->gigs)->toBe([]);

        return;
    }

    $this->folders->folder('left/shut');
    chmod($this->folders->at('left/shut'), 0000);
    ($this->finish)($run = ($this->run)());

    expect($run->failures())->toBe(['shut' => 'The folder could not be opened.'])
        ->and($this->pool->gigs)->toBe([])
        ->and($this->folders->contents('right'))->toBe([]);
});

it('moves a selection, and takes away the folders it empties', function () {
    $this->folders->write('left/src/deep/a.txt', 'one');
    $this->folders->write('left/kept/b.txt', 'two');
    $this->folders->write('left/kept/.DS_Store', 'x');
    $summary = ($this->finish)(($this->run)(Action::MOVE));

    expect($summary->line())->toStartWith('Successfully moved 5 items. ')
        ->and(array_keys($this->folders->contents('left')))->toBe(['kept/', 'kept/.DS_Store'])
        ->and(array_keys($this->folders->contents('right')))->toBe(['kept/', 'kept/b.txt', 'src/', 'src/deep/', 'src/deep/a.txt']);
});

it('takes away a folder that moving a file out of it has emptied, and leaves one that was empty before', function () {
    $this->folders->write('left/one/deep/a.txt', 'one');
    $this->folders->write('left/two/a.txt', 'one');
    $this->folders->write('left/two/b.txt', 'one');
    $this->folders->folder('left/empty');
    ($this->finish)(($this->run)(Action::MOVE, ['one/deep/a.txt', 'two/a.txt']));

    expect(array_keys($this->folders->contents('left')))->toBe(['empty/', 'two/', 'two/b.txt'])
        ->and(array_keys($this->folders->contents('right')))->toBe(['one/', 'one/deep/', 'one/deep/a.txt', 'two/', 'two/a.txt']);
});

it('keeps the source of what could not be moved, and the folders it is in', function () {
    $this->folders->write('left/src/build', 'a file');
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->folder('right/src/build');
    $summary = ($this->finish)(($this->run)(Action::MOVE));

    expect($summary->line())->toStartWith('Moved 2 of 3 items. 1 could not be moved.')
        ->and($this->folders->contents('left'))->toBe(['src/' => '/', 'src/build' => 'a file']);
});

it('counts a folder that could not be taken away as not moved', function () {
    if (posix_geteuid() === 0) {
        expect($this->ended)->toBe([]);

        return;
    }

    $this->folders->folder('left/shut/empty');
    chmod($this->folders->at('left/shut'), 0555);
    $summary = ($this->finish)($run = ($this->run)(Action::MOVE));

    expect([$summary->done, $summary->failed])->toBe([1, 1])
        ->and($run->failures())->toBe(['shut/empty' => 'What was in it was moved, but the folder could not be taken away: Permission denied.']);
});

it('stops: what a worker has is finished, and nothing more is begun', function (Action $action) {
    foreach (range(1, 9) as $number) {
        $this->folders->write("left/src/{$number}.txt", 'x');
    }

    $this->pool->holds = true;
    $run = ($this->run)($action, atOnce: 3);
    $run->start();
    $this->loop->turns();
    $this->pool->release(2);
    $this->loop->turns();
    $run->stop();
    $run->stop();
    $this->loop->turns();
    expect($run->stage)->toBe(Stage::STOPPING)->and($this->ended)->toBe([]);

    for ($turn = 0; $turn < 5; $turn++) {
        $this->pool->release();
        $this->loop->turns();
    }

    // The folder and four files, since three are under way at a time.
    expect($run->stage)->toBe(Stage::OVER)
        ->and($this->ended)->toHaveCount(1)
        ->and([$this->ended[0]->done, $this->ended[0]->total, $this->ended[0]->wasStopped])->toBe([5, 10, true])
        ->and($this->folders->contents('right'))->toHaveCount(5)
        ->and($this->folders->contents('left'))->toHaveCount($action === Action::COPY ? 10 : 6);
})->with(Action::cases());

it('can be stopped before anything was begun, and after it is over', function () {
    $this->folders->write('left/a.txt', 'one');
    $run = ($this->run)();
    $run->stop();
    expect($run->stage)->toBe(Stage::NOT_STARTED);

    ($this->finish)($run);
    $run->stop();
    $this->loop->turns();
    expect($run->stage)->toBe(Stage::OVER)
        ->and($this->ended)->toHaveCount(1)
        ->and($this->ended[0]->wasStopped)->toBeFalse()
        ->and(fn () => $run->start())->toThrow(LogicException::class);
});

it('ends at once when there is nothing to do', function () {
    expect(($this->finish)(($this->run)())->line())->toBe('There was nothing to copy.');
});

it('takes away what a worker that died has left, and goes on', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('right/src/a.txt', 'old');
    $this->pool->isBroken = true;
    $this->pool->holds = true;
    $run = ($this->run)(rows: ['src/a.txt']);
    $run->start();
    $this->loop->turns();
    $task = $this->pool->gigs[0]->task;
    $this->folders->write("right/src/{$task->temporary}", 'o');
    $this->pool->release();
    $this->loop->turns(6);

    expect($run->failures())->toBe(['src/a.txt' => 'The copying broke off. The worker died.'])
        ->and($this->folders->contents('right'))->toBe(['src/' => '/', 'src/a.txt' => 'old']);
});

it('gives every file a temporary name of its own, that no listing takes for one of the user\'s', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'one');
    ($this->finish)(($this->run)());
    $names = array_map(fn (TransferItem $gig) => $gig->task->temporary, $this->pool->gigs);

    expect(array_unique($names))->toHaveCount(2)
        ->and($names)->each->toMatch('/^\.codecompare-[0-9a-f]{16}$/')
        ->and(array_map(TemporaryName::matches(...), $names))->toBe([true, true]);
});

it('never has two files under way that some disks would take for one', function () {
    // On a disk that tells names apart by case both are there, and the other side may not tell them apart.
    $memory = new MemoryFolders(['Readme' => '1', 'README' => '1', 'other' => '1'], [], caseSensitive: true);
    $this->pool->holds = true;
    $tree = $memory->readTree();
    $selection = new Selection($tree);
    $selection->selectAll();
    $plan = new Plan($tree, $selection, Action::COPY, Side::RIGHT);
    $plan->advance(PHP_INT_MAX);
    $run = new Run($plan, $this->pool, $this->loop, fn (Task $task) => new TransferItem($task), fn (string $base, array $folders) => new RemoveEmptyFolders($base, $folders));
    $run->start();
    $this->loop->turns();
    $underWay = array_map(fn (TransferItem $gig) => strtolower($gig->task->to), $this->pool->gigs);

    expect(array_unique($underWay))->toBe($underWay)
        ->and(count($underWay))->toBeLessThan(3);
});

it('begins nothing once the loop has stopped', function () {
    foreach (range(1, 6) as $number) {
        $this->folders->write("left/{$number}.txt", 'x');
    }

    $this->pool->holds = true;
    ($this->run)(atOnce: 2)->start();
    $this->loop->defer(fn () => $this->loop->stop());
    $this->loop->run();
    $this->pool->release();
    $this->loop->turns();

    expect($this->pool->gigs)->toHaveCount(2);
});

it('refuses to have no item under way at a time', function () {
    $this->folders->write('left/a.txt', 'one');

    expect(fn () => ($this->run)(atOnce: 0))->toThrow(InvalidArgumentException::class);
});
