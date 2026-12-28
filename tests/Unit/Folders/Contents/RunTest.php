<?php

use App\Folders\ContentResult;
use App\Folders\Contents\Method;
use App\Folders\Contents\Outcome;
use App\Folders\Runs\Progress;
use App\Folders\Contents\Run;
use App\Folders\Contents\RunState;
use App\Folders\Contents\Summary;
use App\Folders\DisplayFilter;
use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Filters;
use App\Folders\Listing;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Tree;
use App\Gigs\CompareContents;
use App\Text\Settings as TextSettings;
use Tests\Fixtures\HeldPool;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\TurnedLoop;
use Voyager\Contracts\IOPools\WorkerPools\RemoteException;

beforeEach(function () {
    $this->loop = TurnedLoop::make();
    $this->pool = new HeldPool($this->loop);

    /** @var list<list<string>> The names in each notification. */
    $this->batches = [];

    /** @var list<Progress> */
    $this->progress = [];

    /** @var list<Summary> */
    $this->summaries = [];

    $this->makeRun = function (Tree $tree, Method $method = Method::BINARY, int $atOnce = 2, float $batchEvery = 0.0, ?Closure $readFolders = null, TextSettings $settings = new TextSettings): Run {
        $run = new Run(
            $tree,
            $method,
            $this->pool,
            $this->loop,
            fn (mixed ...$pair) => new CompareContents(...$pair),
            $readFolders ?? fn () => null,
            $settings,
            $atOnce,
            $batchEvery,
        );

        $run->onChange(function (array $rows, Progress $progress) {
            $this->batches[] = array_map(fn (Row $row) => $row->relativePath(Side::LEFT), $rows);
            $this->progress[] = $progress;
        });

        $run->onEnd(function (Summary $summary) {
            $this->summaries[] = $summary;
        });

        return $run;
    };

    // A run over everything in a tree, already started.
    $this->startAll = function (Tree $tree, mixed ...$options): Run {
        $run = ($this->makeRun)($tree, ...$options);
        $selection = new Selection($tree);
        $selection->selectAll();
        $run->start($selection);

        return $run;
    };

    $this->treeOf = fn (array $left, ?array $right = null): Tree => new MemoryFolders($left, $right ?? $left)->readTree();
});

// Which pairs, and how many at a time

it('submits one gig for each pair, in order and no more at once than it may', function () {
    $settings = new TextSettings(compareLineEndings: true);
    $tree = ($this->treeOf)(['a' => '1', 'b' => '1', 'c' => '1', 'only' => '1', 'link' => '->a'], ['a' => '1', 'b' => '1', 'c' => '1', 'link' => '->a']);
    ($this->startAll)($tree, method: Method::RULES, settings: $settings);

    expect($this->pool->held())->toBe(['a', 'b'])
        ->and($this->pool->gigs[0])->toEqual(new CompareContents('/left/a', '/right/a', Method::RULES, $settings, false));

    $this->pool->settle('b', ContentResult::BINARY_SAME);
    $this->loop->turns();
    expect($this->pool->held())->toBe(['a', 'c']);

    $this->pool->settle('c', ContentResult::BINARY_SAME);
    $this->loop->turns();
    expect($this->pool->held())->toBe(['a'])
        ->and($this->pool->gigs)->toHaveCount(3)
        ->and($this->summaries)->toBe([]);

    $this->pool->settle('a', ContentResult::BINARY_SAME);
    $this->loop->turns();
    expect($this->summaries)->toHaveCount(1);
});

it('follows links where the comparison of folders does', function () {
    $folders = new MemoryFolders(['a' => '1'], ['a' => '1']);
    ($this->startAll)($folders->readTree(new Settings(followLinks: true)));

    expect($this->pool->gigs[0]->followLinks)->toBeTrue();
});

it('compares a file once that is selected with the folder it is in', function () {
    $folder = ['src' => ['a' => '1', 'b' => '1'], 'c' => '1'];
    $tree = ($this->treeOf)($folder);
    $selection = new Selection($tree);
    $selection->select(MemoryFolders::row($tree, 'src'), Side::LEFT);
    $selection->toggle(MemoryFolders::row($tree, 'src/a'), Side::RIGHT);

    ($this->makeRun)($tree, atOnce: 9)->start($selection);

    expect($this->pool->held())->toBe(['src/a', 'src/b']);
});

it('leaves out hidden rows unless they are asked for', function (bool $includeHidden, array $compared) {
    $folders = new MemoryFolders(['src' => ['a' => '1', 'b' => '1']], ['src' => ['a' => '1', 'b' => '2']]);
    $tree = $folders->readTree(filters: new Filters(DisplayFilter::DIFFERENCES));
    $selection = new Selection($tree);
    $selection->selectAll();

    ($this->makeRun)($tree)->start($selection, $includeHidden);

    expect($this->pool->held())->toBe($compared);
})->with([[false, ['src/b']], [true, ['src/a', 'src/b']]]);

it('compares again what already has a result', function () {
    $tree = ($this->treeOf)(['a' => '1']);
    $row = MemoryFolders::row($tree, 'a');
    $tree->record($row, ContentResult::IMPORTANT_DIFFERENCES);

    ($this->startAll)($tree);
    $this->pool->settle('a', ContentResult::BINARY_SAME);
    $this->loop->turns();

    expect($row->contentResult)->toBe(ContentResult::BINARY_SAME);
});

it('goes by the selection as it was when the run was started', function () {
    $folders = new MemoryFolders(['src' => ['a' => '1'], 'b' => '1'], ['src' => ['a' => '1'], 'b' => '1']);
    $tree = $folders->tree();
    [$base] = $tree->nextReads(1);
    $folders->answer($tree, $base);
    $selection = new Selection($tree);
    $selection->select(MemoryFolders::row($tree, 'src'));
    $run = ($this->makeRun)($tree);
    $run->start($selection);

    $selection->select(MemoryFolders::row($tree, 'b'));
    $folders->finish($tree);
    $run->foldersRead();

    expect($this->pool->held())->toBe(['src/a']);
});

// Folders that have not been read

it('reads the selected folders first, and all that is beneath them', function () {
    $folder = ['src' => ['deep' => ['a' => '1'], 'b' => '1'], 'c' => '1'];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();
    [$base] = $tree->nextReads(1);
    $folders->answer($tree, $base);
    $tree->stop();
    $asked = 0;

    $run = ($this->startAll)($tree, atOnce: 9, readFolders: function () use (&$asked) {
        $asked++;
    });

    expect($run->state)->toBe(RunState::READING)
        ->and($asked)->toBe(1)
        ->and($run->progress()->total)->toBe(0)
        ->and($this->pool->held())->toBe([]);

    [$src] = $tree->nextReads();
    $folders->answer($tree, $src);
    $run->foldersRead();

    expect($run->state)->toBe(RunState::READING)
        ->and($this->pool->held())->toBe([]);

    $folders->finish($tree);
    $run->foldersRead();

    expect($run->state)->toBe(RunState::COMPARING)
        ->and($this->pool->held())->toBe(['src/deep/a', 'src/b', 'c'])
        ->and($folders->asked)->toBe(['/left', '/left/src', '/left/src/deep']);
});

it('compares at once when the folders are read while it asks for them', function () {
    $folder = ['src' => ['deep' => ['a' => '1']]];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();
    [$base] = $tree->nextReads(1);
    $folders->answer($tree, $base);
    $run = null;
    $run = ($this->makeRun)($tree, readFolders: function () use ($folders, $tree, &$run) {
        $folders->finish($tree);
        $run->foldersRead();
    });
    $selection = new Selection($tree);
    $selection->selectAll();

    $run->start($selection);

    expect($run->state)->toBe(RunState::COMPARING)
        ->and($this->pool->held())->toBe(['src/deep/a'])
        ->and($this->pool->gigs)->toHaveCount(1);
});

it('does not wait for folders nobody selected', function () {
    $folder = ['a' => '1', 'other' => ['b' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();
    [$base] = $tree->nextReads(1);
    $folders->answer($tree, $base);
    $selection = new Selection($tree);
    $selection->select(MemoryFolders::row($tree, 'a'));

    ($this->makeRun)($tree)->start($selection);

    expect($tree->isReading())->toBeTrue()
        ->and($this->pool->held())->toBe(['a']);
});

it('can be cancelled while folders are being read', function () {
    $folder = ['src' => ['a' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();
    [$base] = $tree->nextReads(1);
    $folders->answer($tree, $base);
    $run = ($this->startAll)($tree);

    $run->cancel();
    $folders->finish($tree);
    $run->foldersRead();
    $this->loop->turns();

    expect($run->state)->toBe(RunState::CANCELLED)
        ->and($this->pool->gigs)->toBe([])
        ->and($this->summaries)->toHaveCount(1);
});

// Results and rows

it('changes the status of a row by its result', function (string $left, string $right, Status $before, ContentResult $result, Status $after) {
    $tree = ($this->treeOf)(['src' => ['a' => $left]], ['src' => ['a' => $right]]);
    $row = MemoryFolders::row($tree, 'src/a');
    expect($row->status)->toBe($before);

    ($this->startAll)($tree);
    $this->pool->settle('src/a', $result);
    $this->loop->turns();

    expect($row->status)->toBe($after)
        ->and($row->contentResult)->toBe($result)
        ->and($row->parent->statuses())->toBe([$after]);
})->with([
    'identical files with different times' => ['5@2000', '5@1000', Status::LEFT_NEWER, ContentResult::BINARY_SAME, Status::SAME],
    'other bytes under equal size and time' => ['5', '5', Status::SAME, ContentResult::BINARY_DIFFERENT, Status::DIFFERENT],
    'only line endings' => ['5', '6', Status::DIFFERENT, ContentResult::RULES_SAME, Status::SAME],
]);

it('gives the rows of one batch in one notification', function () {
    ($this->startAll)(($this->treeOf)(['a' => '1', 'b' => '1', 'c' => '1', 'd' => '1']), atOnce: 3);
    $this->loop->turns(1);
    expect($this->batches)->toBe([['a', 'b', 'c']]);

    foreach (['a', 'c', 'b'] as $name) {
        $this->pool->settle($name, ContentResult::BINARY_SAME);
    }

    $this->loop->turns();

    expect($this->batches)->toHaveCount(2)
        ->and($this->batches[1])->toEqualCanonicalizing(['a', 'b', 'c', 'd'])
        ->and($this->progress[1]->done)->toBe(3);
});

it('holds results back until the batch is due, and gives the last ones at once', function () {
    $tree = ($this->treeOf)(['a' => '1', 'b' => '1', 'c' => '1']);
    ($this->startAll)($tree, batchEvery: 3600.0);
    $this->loop->turns();
    expect($this->batches)->toHaveCount(1);

    foreach (['a', 'b'] as $name) {
        $this->pool->settle($name, ContentResult::BINARY_DIFFERENT);
        $this->loop->turns();
    }

    expect($this->batches)->toHaveCount(1)
        ->and(MemoryFolders::row($tree, 'a')->status)->toBe(Status::SAME)
        ->and($this->pool->held())->toBe(['c']);

    $this->pool->settle('c', ContentResult::BINARY_DIFFERENT);
    $this->loop->turns();

    expect($this->batches)->toHaveCount(2)
        ->and($tree->root->statuses())->toBe([Status::DIFFERENT])
        ->and($this->summaries)->toHaveCount(1);
});

it('refuses the result of a pair that has changed since, and drops what was known of it', function () {
    $folders = new MemoryFolders(['a' => '1'], ['a' => '1']);
    $tree = $folders->readTree();
    $row = MemoryFolders::row($tree, 'a');
    $run = ($this->startAll)($tree);

    $folders->left = ['a' => '2'];
    $tree->refresh();
    $folders->finish($tree);
    $this->pool->settle('a', ContentResult::BINARY_SAME);
    $this->loop->turns();

    expect($row->contentResult)->toBe(ContentResult::NOT_COMPARED)
        ->and($row->status)->toBe(Status::DIFFERENT)
        ->and($run->outcome($row))->toEqual(Outcome::changed())
        ->and($run->failures())->toBe([$row])
        ->and($this->summaries[0]->errors())->toBe(1)
        ->and($this->summaries[0]->same())->toBe(0);
});

it('takes an earlier result off a pair that changed while it was compared', function () {
    $tree = ($this->treeOf)(['a' => '1@2000'], ['a' => '1']);
    $row = MemoryFolders::row($tree, 'a');
    $tree->record($row, ContentResult::BINARY_SAME);
    expect($row->status)->toBe(Status::SAME);

    $run = ($this->startAll)($tree);
    $this->pool->settle('a', Outcome::changed());
    $this->loop->turns();

    expect($row->contentResult)->toBe(ContentResult::NOT_COMPARED)
        ->and($row->status)->toBe(Status::LEFT_NEWER)
        ->and($run->failures())->toBe([$row]);
});

it('compares the pair a waiting row holds when its turn comes, and passes over one that has gone', function () {
    $folder = ['a' => '1', 'b' => '1', 'c' => '1', 'd' => '1'];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree();
    $run = ($this->startAll)($tree, atOnce: 1);

    $folders->left = ['a' => '1', 'c' => '1', 'd' => '7'];
    $folders->right = ['a' => '1', 'b' => '1', 'd' => '1'];
    $tree->refresh();
    $folders->finish($tree);
    $this->pool->settle('a', ContentResult::BINARY_SAME);
    $this->loop->turns();
    expect($this->pool->held())->toBe(['d']);

    $this->pool->settle('d', ContentResult::BINARY_DIFFERENT);
    $this->loop->turns();

    expect(MemoryFolders::row($tree, 'd')->contentResult)->toBe(ContentResult::BINARY_DIFFERENT)
        ->and($run->failures())->toBe([])
        ->and($run->progress()->done)->toBe(4)
        ->and($this->summaries[0]->compared())->toBe(2);
});

// Progress

it('never goes backwards, by bytes when every size is known', function () {
    $tree = ($this->treeOf)(['a' => '10', 'b' => '0', 'c' => '70'], ['a' => '30', 'b' => '0', 'c' => '90']);
    $run = ($this->startAll)($tree, atOnce: 3);
    $this->loop->turns(1);

    expect($run->progress()->fraction())->toBe(0.0)
        ->and($run->progress()->current)->toBe('a');

    $seen = [];

    foreach (['c' => [160, 0.8, 'a'], 'b' => [160, 0.8, 'a'], 'a' => [200, 1.0, null]] as $name => $expected) {
        $this->pool->settle($name, ContentResult::BINARY_SAME);
        $this->loop->turns();
        $progress = $run->progress();
        $seen[] = $progress->done;
        expect([$progress->bytesDone, $progress->fraction(), $progress->current])->toBe($expected)
            ->and([$progress->total, $progress->bytesTotal])->toBe([3, 200]);
    }

    $fractions = array_map(fn (Progress $progress) => $progress->fraction(), $this->progress);
    $sorted = $fractions;
    sort($sorted);

    expect($seen)->toBe([1, 2, 3])
        ->and($fractions)->toBe($sorted)
        ->and($run->progress()->remaining())->toBe(0);
});

it('goes by pairs when a size is not known or nothing has a size', function (?int $size) {
    $tree = new Tree('/left', '/right');
    [$read] = $tree->nextReads();
    $entries = [new Entry('a', EntryKind::FILE, $size, 1000), new Entry('b', EntryKind::FILE, 0, 1000)];
    $tree->arrive($read, Side::LEFT, new Listing('/left', $entries));
    $tree->arrive($read, Side::RIGHT, new Listing('/right', $entries));
    $run = ($this->startAll)($tree);

    $this->pool->settle('a', ContentResult::BINARY_SAME);
    $this->loop->turns();

    expect($run->progress()->fraction())->toBe(0.5)
        ->and($run->progress()->bytesTotal)->toBeNull()
        ->and($run->progress()->bytesDone)->toBeNull();
})->with([null, 0]);

it('knows which rows are being compared', function () {
    $tree = ($this->treeOf)(['a' => '1', 'b' => '1']);
    $run = ($this->startAll)($tree, atOnce: 1);
    [$a, $b] = $tree->root->children;
    expect([$run->isComparing($a), $run->isComparing($b)])->toBe([true, false]);

    $this->pool->settle('a', ContentResult::BINARY_SAME);
    $this->loop->turns();
    expect([$run->isComparing($a), $run->isComparing($b)])->toBe([false, true]);
});

// Failures

it('counts a pair that could not be compared, keeps its status, and goes on', function () {
    $tree = ($this->treeOf)(['a' => '1', 'b' => '1@2000', 'c' => '1'], ['a' => '1', 'b' => '1', 'c' => '1']);
    [$a, $b, $c] = $tree->root->children;
    $run = ($this->startAll)($tree, atOnce: 1);

    $this->pool->settle('a', Outcome::failed('The file could not be opened.'));
    $this->loop->turns();
    $this->pool->settle('b', new RemoteException(DomainException::class, 'nope', ''));
    $this->loop->turns();
    expect($run->progress()->errors)->toBe(2);

    $this->pool->settle('c', ContentResult::BINARY_SAME);
    $this->loop->turns();

    expect([$a->contentResult, $b->contentResult, $c->contentResult])->toBe([ContentResult::NOT_COMPARABLE, ContentResult::NOT_COMPARABLE, ContentResult::BINARY_SAME])
        ->and([$a->status, $b->status])->toBe([Status::SAME, Status::LEFT_NEWER])
        ->and($run->failures())->toBe([$a, $b])
        ->and($run->outcome($a)->problem)->toBe('The file could not be opened.')
        ->and($run->outcome($b)->problem)->toBe('The comparison broke off. DomainException: nope')
        ->and($run->outcome($c)->problem)->toBeNull()
        ->and($run->state)->toBe(RunState::FINISHED)
        ->and((string) $this->summaries[0])->toStartWith('3 compared: 1 same, 0 different, 2 errors in ');
});

it('counts the pairs of a pool that takes no gigs, and ends', function () {
    $this->pool->refusal = new RuntimeException('no worker could be started');
    $tree = ($this->treeOf)(['a' => '1', 'b' => '1', 'c' => '1']);

    $run = ($this->startAll)($tree);
    $this->loop->turns();

    expect($run->state)->toBe(RunState::FINISHED)
        ->and($run->failures())->toHaveCount(3)
        ->and($run->outcome($tree->root->children[0])->problem)->toContain('no worker could be started');
});

// Cancelling

it('keeps finished rows, leaves the others as they were, and discards what still arrives', function () {
    $tree = ($this->treeOf)(array_fill_keys(['a', 'b', 'c', 'd', 'e'], '1'));
    [$a, $b, $c, $d, $e] = $tree->root->children;
    $tree->record($c, ContentResult::RULES_SAME);
    $run = ($this->startAll)($tree, batchEvery: 3600.0);
    $this->loop->turns();

    foreach (['a', 'b'] as $name) {
        $this->pool->settle($name, ContentResult::BINARY_DIFFERENT);
        $this->loop->turns();
    }

    expect($this->pool->held())->toBe(['c', 'd']);
    $run->cancel();

    expect($run->state)->toBe(RunState::CANCELLED)
        ->and(array_column([$a, $b, $c, $d, $e], 'contentResult'))->toBe([
            ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::RULES_SAME, ContentResult::NOT_COMPARED, ContentResult::NOT_COMPARED,
        ])
        ->and(array_filter([$a, $b, $c, $d, $e], $run->isComparing(...)))->toBe([]);

    $this->loop->turns();
    $this->pool->settle('c', ContentResult::BINARY_DIFFERENT);
    $this->pool->settle('d', new RuntimeException('late'));
    $this->loop->turns();
    $run->cancel();
    $this->loop->turns();

    expect($c->contentResult)->toBe(ContentResult::RULES_SAME)
        ->and($d->contentResult)->toBe(ContentResult::NOT_COMPARED)
        ->and($this->pool->gigs)->toHaveCount(4)
        ->and($run->failures())->toBe([])
        ->and($this->batches)->toHaveCount(2)
        ->and($this->batches[1])->toEqualCanonicalizing(['a', 'b', 'c', 'd'])
        ->and($this->progress[1]->current)->toBeNull()
        ->and($this->summaries)->toHaveCount(1)
        ->and($this->summaries[0]->wasCancelled)->toBeTrue()
        ->and((string) $this->summaries[0])->toStartWith('2 of 5 compared: 0 same, 2 different, 0 errors in ');
});

it('can be cancelled from a notification', function () {
    $run = ($this->startAll)(($this->treeOf)(['a' => '1', 'b' => '1', 'c' => '1']));
    $run->onChange(fn () => $run->cancel());

    $this->loop->turns(4);

    expect($run->state)->toBe(RunState::CANCELLED)
        ->and($this->summaries)->toHaveCount(1)
        ->and($this->pool->gigs)->toHaveCount(2);
});

it('is cancelled when the loop stops, and starts nothing more', function () {
    $run = ($this->startAll)(($this->treeOf)(['a' => '1', 'b' => '1', 'c' => '1']));
    $this->loop->onStop(fn () => $this->pool->settle('a', new RuntimeException('The pool shut down.')));
    $this->loop->at(0, fn () => $this->loop->stop());

    $this->loop->run();

    expect($run->state)->toBe(RunState::CANCELLED)
        ->and($run->failures())->toBe([])
        ->and($this->pool->gigs)->toHaveCount(2);
});

// The end

it('ends on a later turn when there is nothing to compare', function () {
    $run = ($this->startAll)(($this->treeOf)(['a' => '1'], ['b' => '1']));
    expect($this->summaries)->toBe([]);

    $this->loop->turns(1);

    expect($run->state)->toBe(RunState::FINISHED)
        ->and($this->summaries)->toHaveCount(1)
        ->and($this->summaries[0]->compared())->toBe(0);
});

it('sums up by result', function () {
    $results = [
        'a' => ContentResult::BINARY_SAME,
        'b' => ContentResult::RULES_SAME,
        'c' => ContentResult::UNIMPORTANT_DIFFERENCES,
        'd' => ContentResult::IMPORTANT_DIFFERENCES,
        'e' => ContentResult::BINARY_DIFFERENT,
        'f' => ContentResult::NOT_COMPARABLE,
        'g' => ContentResult::IMPORTANT_DIFFERENCES,
    ];
    ($this->startAll)(($this->treeOf)(array_fill_keys(array_keys($results), '1')), method: Method::RULES, atOnce: 9);

    foreach ($results as $name => $result) {
        $this->pool->settle($name, $result);
    }

    $this->loop->turns();
    [$summary] = $this->summaries;

    expect([$summary->compared(), $summary->same(), $summary->unimportant(), $summary->different(), $summary->errors()])->toBe([7, 2, 1, 3, 1])
        ->and($summary->count(ContentResult::RULES_SAME))->toBe(1)
        ->and($summary->count(ContentResult::IMPORTANT_DIFFERENCES))->toBe(2)
        ->and($summary->wasCancelled)->toBeFalse()
        ->and($summary->seconds)->toBeGreaterThan(0.0)
        ->and((string) $summary)->toStartWith('7 compared: 2 same, 1 unimportant, 3 different, 1 error in ');
});

it('writes the summary as specified', function (Method $method, array $counts, float $seconds, string $text) {
    expect((string) new Summary($method, $counts, array_sum($counts), $seconds, false))->toBe($text);
})->with([
    [Method::RULES, ['BINARY_SAME' => 100, 'RULES_SAME' => 20, 'UNIMPORTANT_DIFFERENCES' => 3, 'IMPORTANT_DIFFERENCES' => 5], 1.4, '128 compared: 120 same, 3 unimportant, 5 different, 0 errors in 1.4 s'],
    [Method::BINARY, ['BINARY_SAME' => 12_000], 125.2, '12,000 compared: 12,000 same, 0 different, 0 errors in 2 min 5 s'],
    [Method::CRC, ['NOT_COMPARABLE' => 1, 'NOT_COMPARED' => 1], 59.97, '2 compared: 0 same, 0 different, 2 errors in 1 min 0 s'],
]);

it('runs two at a time over one tree without mixing them up', function () {
    $tree = ($this->treeOf)(['a' => '1', 'b' => '1']);
    [$a, $b] = $tree->root->children;
    $first = ($this->makeRun)($tree);
    $second = ($this->makeRun)($tree);
    $selection = new Selection($tree);
    $selection->select($a);
    $first->start($selection);
    $selection->select($b);
    $second->start($selection);

    $first->cancel();
    $this->pool->settle('b', ContentResult::BINARY_DIFFERENT);
    $this->loop->turns();

    expect([$first->state, $second->state])->toBe([RunState::CANCELLED, RunState::FINISHED])
        ->and([$a->status, $b->status])->toBe([Status::SAME, Status::DIFFERENT]);
});

it('lets a mistake in a listener be seen', function () {
    $run = ($this->startAll)(($this->treeOf)(['a' => '1']));
    $run->onEnd(fn () => throw new DomainException('in the listener'));
    $this->pool->settle('a', ContentResult::BINARY_SAME);

    expect(fn () => $this->loop->turns(3))->toThrow(DomainException::class, 'in the listener');
});

it('is started once, and with room for a pair', function () {
    $tree = ($this->treeOf)(['a' => '1']);
    $run = ($this->startAll)($tree);

    expect(fn () => $run->start(new Selection($tree)))->toThrow(LogicException::class)
        ->and(fn () => ($this->makeRun)($tree, atOnce: 0))->toThrow(InvalidArgumentException::class);
});
