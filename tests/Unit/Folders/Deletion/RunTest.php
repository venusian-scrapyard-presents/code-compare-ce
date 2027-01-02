<?php

use App\Folders\Runs\Progress;
use App\Folders\Deletion\Item;
use App\Folders\Deletion\Plan;
use App\Folders\Deletion\Run;
use App\Folders\Runs\Stage;
use App\Folders\Deletion\Summary;
use App\Folders\Deletion\Task;
use App\Folders\Selection;
use App\Folders\Side;
use App\Gigs\DeleteItem;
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
    $this->trashed = [];

    // What stands in for the system's trash: a folder beside the two, which takes what it is given.
    $this->trash = function (string $path): ?string {
        $this->trashed[] = substr($path, strlen($this->folders->at('')));

        return rename($path, $this->folders->at('trash').'/'.count($this->trashed).'-'.basename($path)) ? null : 'The trash did not take it.';
    };

    // A run over the rows named, as `L:path` or `R:path`, or over everything on both sides.
    $this->run = function (array $rows = [], bool $toTrash = false, int $atOnce = 4, int $trashedATurn = 25, ?Closure $trash = null): Run {
        $this->tree = $this->folders->tree();
        $this->tree->read($this->tree->root->children);
        $this->folders->readOn($this->tree);
        $this->tree->openAll();
        $this->folders->readOn($this->tree);
        $selection = new Selection($this->tree);

        foreach ($rows as $row) {
            $selection->toggle(MemoryFolders::row($this->tree, substr($row, 2)), $row[0] === 'L' ? Side::LEFT : Side::RIGHT);
        }

        if ($rows === []) {
            $selection->selectAll();
        }

        $plan = new Plan($this->tree, $selection, Side::cases());
        $plan->advance(PHP_INT_MAX);

        return new Run(
            $plan, $this->pool, $this->loop,
            fn (Task $task) => new DeleteItem($task),
            $toTrash ? $trash ?? $this->trash : null,
            $atOnce, batchEvery: 0.0, trashedATurn: $trashedATurn,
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

        $this->loop->turns();

        return $this->ended[0];
    };
    $this->left = fn () => array_keys($this->folders->contents('left'));
    $this->right = fn () => array_keys($this->folders->contents('right'));
});

afterEach(fn () => $this->folders->remove());

it('deletes a selection for good, every folder after what is in it, and tells how far it is', function () {
    $this->folders->write('left/src/deep/a.txt', 'one');
    $this->folders->write('left/src/b.txt', 'two');
    $this->folders->folder('left/empty');
    $this->folders->write('left/c.txt', 'three');
    $this->folders->write('right/c.txt', 'three');
    $summary = ($this->finish)($run = ($this->run)(['L:src', 'L:empty', 'L:c.txt']));

    expect(($this->left)())->toBe([])
        ->and(($this->right)())->toBe(['c.txt'])
        ->and([$summary->done, $summary->failed, $summary->total, $summary->wasStopped, $summary->toTrash])->toBe([6, 0, 6, false, false])
        ->and($summary->line())->toStartWith('Successfully deleted 6 items. Completed in ')
        ->and($run->stage)->toBe(Stage::OVER)
        ->and(array_last($this->told)->fraction())->toBe(1.0)
        ->and($this->ended)->toHaveCount(1)
        ->and(array_map(fn (DeleteItem $gig) => $gig->task->path, $this->pool->gigs))->toBe(['empty', 'src/deep/a.txt', 'src/deep', 'src/b.txt', 'src', 'c.txt']);
});

it('deletes on both sides what is selected on both', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'one');
    $this->folders->write('right/kept.txt', 'kept');
    $this->folders->write('left/kept.txt', 'kept');
    $summary = ($this->finish)(($this->run)(['L:a.txt', 'R:a.txt']));

    expect(($this->left)())->toBe(['kept.txt'])
        ->and(($this->right)())->toBe(['kept.txt'])
        ->and($summary->done)->toBe(2);
});

it('begins a folder only when no worker has anything inside it', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('left/src/b.txt', 'two');
    $this->pool->holds = true;
    $run = ($this->run)(['L:src']);
    $run->start();
    $this->loop->turns();
    $given = fn () => array_map(fn (DeleteItem $gig) => $gig->task->path, $this->pool->gigs);

    expect($given())->toBe(['src/a.txt', 'src/b.txt'])
        ->and($run->isWorkingOn(MemoryFolders::row($this->tree, 'src/a.txt')))->toBeTrue();

    $this->pool->release(1);
    $this->loop->turns();
    expect($given())->toBe(['src/a.txt', 'src/b.txt']);

    $this->pool->release();
    $this->loop->turns();
    expect($given())->toBe(['src/a.txt', 'src/b.txt', 'src']);

    $this->pool->release();
    $this->loop->turns();
    expect(($this->left)())->toBe([])
        ->and($this->ended[0]->done)->toBe(3);
});

it('keeps a folder with what could not be deleted in it, and says why for each', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $path = $this->folders->write('left/src/b.txt', 'two');
    $run = ($this->run)(['L:src']);
    file_put_contents($path, 'two, and edited since');
    $summary = ($this->finish)($run);

    expect(($this->left)())->toBe(['src/', 'src/b.txt'])
        ->and([$summary->done, $summary->failed, $summary->total])->toBe([1, 2, 3])
        ->and($summary->line())->toStartWith('1 of 3 items deleted. 2 could not be deleted.')
        ->and(array_map(fn (array $failure) => [$failure[0]->path, $failure[1]], $run->failures()))->toBe([
            ['src/b.txt', 'It has changed since the folders were read.'],
            ['src', 'It still holds “b.txt”, which was not deleted.'],
        ]);
});

it('stops after what the workers have, and leaves the rest as it was', function () {
    foreach (range(1, 8) as $number) {
        $this->folders->write("left/f{$number}.txt", 'x');
    }

    $this->pool->holds = true;
    $run = ($this->run)(atOnce: 2);
    $run->start();
    $this->loop->turns();
    $run->stop();
    expect($run->stage)->toBe(Stage::STOPPING);

    $this->pool->release();
    $this->loop->turns();

    expect(($this->left)())->toHaveCount(6)
        ->and($this->ended[0]->wasStopped)->toBeTrue()
        ->and([$this->ended[0]->done, $this->ended[0]->total])->toBe([2, 8])
        ->and($run->stage)->toBe(Stage::OVER);
});

it('says so when a worker breaks off, and goes on with the others', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->pool->isBroken = true;
    $summary = ($this->finish)($run = ($this->run)());

    expect($summary->failed)->toBe(1)
        ->and($run->failures()[0][1])->toBe('The deleting broke off. The worker died.')
        ->and(($this->left)())->toBe(['a.txt']);
});

it('puts each item in the trash in one piece, a folder with what is in it', function () {
    $this->folders->folder('trash');
    $this->folders->write('left/src/deep/a.txt', 'one');
    $this->folders->write('left/src/b.txt', 'two');
    $this->folders->write('left/c.txt', 'three');
    $this->folders->write('right/c.txt', 'three');
    $summary = ($this->finish)(($this->run)(['L:src', 'L:c.txt'], toTrash: true));

    expect(($this->left)())->toBe([])
        ->and($this->trashed)->toBe(['left/src', 'left/c.txt'])
        ->and(array_keys($this->folders->contents('trash')))->toBe(['1-src/', '1-src/b.txt', '1-src/deep/', '1-src/deep/a.txt', '2-c.txt'])
        ->and($this->pool->gigs)->toBe([])
        ->and([$summary->done, $summary->failed, $summary->total, $summary->toTrash])->toBe([5, 0, 5, true])
        ->and($summary->line())->toStartWith('Successfully moved 5 items to the Trash. Completed in ')
        ->and($this->ended)->toHaveCount(1);
});

it('puts nothing in the trash that has changed since the folders were read', function () {
    $this->folders->folder('trash');
    $path = $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'two');
    $run = ($this->run)(toTrash: true);
    file_put_contents($path, 'edited since');
    $summary = ($this->finish)($run);

    expect(($this->left)())->toBe(['a.txt'])
        ->and([$summary->done, $summary->failed])->toBe([1, 1])
        ->and($run->failures()[0][1])->toBe('It has changed since the folders were read.');
});

it('says why the trash did not take something, and counts a folder with all that is in it', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('left/src/b.txt', 'two');
    $run = ($this->run)(['L:src'], toTrash: true, trash: fn (string $path) => 'This disk has no trash.');
    $summary = ($this->finish)($run);

    expect([$summary->done, $summary->failed, $summary->total])->toBe([0, 3, 3])
        ->and(array_map(fn (array $failure) => [$failure[0]->path, $failure[1]], $run->failures()))->toBe([['src', 'This disk has no trash.']])
        ->and(($this->left)())->toBe(['src/', 'src/a.txt', 'src/b.txt']);
});

it('puts some items in the trash each turn of the loop, and stops between them', function () {
    $this->folders->folder('trash');

    foreach (range(1, 9) as $number) {
        $this->folders->write("left/f{$number}.txt", 'x');
    }

    $run = ($this->run)(toTrash: true, trashedATurn: 2);
    $run->start();
    expect($this->trashed)->toHaveCount(2);

    $this->loop->turns(1);
    expect($this->trashed)->toHaveCount(4)
        ->and($this->ended)->toBe([]);

    $run->stop();
    $this->loop->turns();
    $this->loop->turns();

    expect($this->trashed)->toHaveCount(4)
        ->and($this->ended)->toHaveCount(1)
        ->and($this->ended[0]->wasStopped)->toBeTrue()
        ->and($this->ended[0]->line())->toContain('4 of 9 items moved to the Trash.');
});

it('names the folders whose listings have changed, those nearer the top first', function () {
    $this->folders->write('left/src/deep/a.txt', 'one');
    $this->folders->write('left/c.txt', 'three');
    $run = ($this->run)(['L:src/deep/a.txt', 'L:c.txt']);

    expect(array_map(fn ($row) => $row->level, $run->folders()))->toBe([-1, 1]);
});

it('has nothing to do for an empty plan, and ends at once', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->tree = $this->folders->tree();
    $plan = new Plan($this->tree, new Selection($this->tree), Side::cases());
    $plan->advance(PHP_INT_MAX);
    $run = new Run($plan, $this->pool, $this->loop, fn (Task $task) => new DeleteItem($task), batchEvery: 0.0)
        ->onEnd(function (Summary $summary) {
            $this->ended[] = $summary;
        });
    $run->start();
    $this->loop->turns();

    expect($this->ended[0]->line())->toBe('There was nothing to delete.');
});

it('goes on with the rest when the trash breaks off, and leaves the file where it is', function () {
    $this->folders->folder('trash');
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'one');
    $run = ($this->run)(toTrash: true, trash: fn (string $path) => str_ends_with($path, 'a.txt') ? throw new RuntimeException('No answer.') : ($this->trash)($path));
    $summary = ($this->finish)($run);

    expect([$summary->done, $summary->failed])->toBe([1, 1])
        ->and($run->failures()[0][1])->toBe('It could not be moved to the Trash. No answer.')
        ->and(($this->left)())->toBe(['a.txt']);
});

it('refuses to have no item under way at a time', function () {
    $this->folders->write('left/a.txt', 'one');

    expect(fn () => ($this->run)(atOnce: 0))->toThrow(InvalidArgumentException::class);
});
