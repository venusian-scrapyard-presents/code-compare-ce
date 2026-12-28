<?php

use App\Folders\ContentResult;
use App\Folders\Contents\Fallback;
use App\Folders\Contents\Method;
use App\Folders\Contents\Outcome;
use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Status;
use App\Gigs\CompareContents;
use App\Sessions\AppSettings;
use App\Sessions\ContentCompareChoice;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\Change;
use App\Workspace\ContentAnswer;
use App\Workspace\ContentCompare;
use App\Workspace\Tab;
use App\Workspace\Workspace;
use Tests\Fixtures\AnsweredContentQuestion;
use Tests\Fixtures\HeldPool;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TurnedLoop;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, $this->settings = new AppSettings);
    $this->loop = TurnedLoop::make();
    $this->pool = new HeldPool($this->loop);
    $this->question = new AnsweredContentQuestion;
    $this->contents = new ContentCompare($this->workspace, $this->settings, $this->question, $this->pool, $this->loop, fn (mixed ...$pair) => new CompareContents(...$pair), batchEvery: 0.0);

    // src holds a and b; c, d, e and f are beside it, and mine is on the left only.
    $folder = ['src' => ['a' => '1', 'b' => '1'], 'c' => '1', 'd' => '1', 'e' => '1', 'f' => '1'];
    $this->folders = new MemoryFolders([...$folder, 'mine' => '1'], $folder);
    $this->open = function (?Filters $filters = null): Tab {
        $tab = $this->workspace->start(Session::folders('/left', '/right'));
        $tab->content->load($this->folders->readTree(filters: $filters));

        return $tab;
    };
    $this->tab = ($this->open)();
    $this->row = fn (string $name): Row => MemoryFolders::row($this->tab->content->tree, $name);
    $this->ask = function (ContentAnswer $answer): void {
        $this->contents->ask($this->tab);
        $this->question->answer($answer);
        $this->loop->turns();
    };
    $this->settle = function (ContentResult|Outcome $end, string ...$names): void {
        foreach ($names as $name) {
            $this->pool->settle($name, $end);
            $this->loop->turns();
        }
    };
});

afterEach(fn () => StoredApp::end($this));

it('offers rules the first time, and after that what was chosen last', function () {
    $this->tab->content->selection->selectAll();
    $this->contents->ask($this->tab);
    $this->question->answer(null);
    ($this->ask)(new ContentAnswer(Method::CRC));
    $this->contents->ask($this->tab);

    expect($this->question->offered)->toBe([Method::RULES, Method::RULES, Method::CRC])
        ->and(new AppSettings()->contentCompareChoice())->toEqual(new ContentCompareChoice(Method::CRC));
});

it('compares nothing when the user cancels, and asks one question at a time', function () {
    $this->tab->content->selection->selectAll();
    $this->contents->ask($this->tab);
    $this->contents->ask($this->tab);
    expect($this->question->offered)->toHaveCount(1);

    $this->question->answer(null);
    $this->loop->turns();
    expect($this->pool->gigs)->toBe([])
        ->and($this->tab->content->runs)->toBe([])
        ->and($this->settings->lastContentMethod())->toBeNull();
});

it('compares the selection by the chosen method, and marks what is being compared', function () {
    $this->tab->content->selection->select(($this->row)('src'), Side::LEFT);
    ($this->ask)(new ContentAnswer(Method::BINARY));
    $folders = $this->tab->content;

    expect($this->pool->held())->toBe(['src/a', 'src/b'])
        ->and($this->pool->gigs[0]->method)->toBe(Method::BINARY)
        ->and($folders->isWorkingOn(($this->row)('src/a')))->toBeTrue()
        ->and($folders->isWorkingOn(($this->row)('c')))->toBeFalse()
        ->and([$folders->runs[0]->line(), $folders->runs[0]->remaining(), $folders->runs[0]->errors()])->toBe(['Comparing src/a', '2 remaining', ''])
        ->and($folders->isWorking())->toBeTrue();

    ($this->settle)(ContentResult::BINARY_DIFFERENT, 'src/a');
    expect(($this->row)('src/a')->status)->toBe(Status::DIFFERENT)
        ->and($folders->isWorkingOn(($this->row)('src/a')))->toBeFalse();

    ($this->settle)(ContentResult::BINARY_SAME, 'src/b');
    expect($folders->runs[0]->line())->toStartWith('Successfully compared 2 items. Completed in 0.')
        ->and($folders->runs[0]->isOver())->toBeTrue()
        ->and($folders->isWorking())->toBeFalse();
});

it('tells the workspace of the beginning and the end only, and its own listeners of the rest', function () {
    $this->tab->content->selection->selectAll();
    [$told, $heard] = [0, 0];
    $this->workspace->onChange(function () use (&$told) {
        $told++;
    });
    $stop = $this->contents->onProgress(function (Tab $tab) use (&$heard) {
        $heard += $tab === $this->tab ? 1 : 0;
    });
    $this->contents->start($this->tab, new ContentAnswer(Method::BINARY));
    $this->loop->turns();
    expect([$told, $heard])->toBe([1, 1]);

    ($this->settle)(ContentResult::BINARY_SAME, 'src/a', 'src/b', 'c', 'd', 'e');
    expect($told)->toBe(1);

    ($this->settle)(ContentResult::BINARY_SAME, 'f');
    expect($told)->toBe(2)->and($heard)->toBeGreaterThan(1);

    $stop();
    $before = $heard;
    $this->contents->start($this->tab, new ContentAnswer(Method::BINARY));
    $this->loop->turns();
    expect($heard)->toBe($before);
});

it('leaves only what differs under Show Differences, folders included, and nothing hidden selected', function () {
    foreach (['src' => ['a' => '2', 'b' => '2'], 'c' => '2', 'd' => '2'] as $name => $contents) {
        $this->folders->right[$name] = $contents;
    }

    $this->workspace->close($this->tab);
    $this->tab = ($this->open)(new Filters(DisplayFilter::DIFFERENCES));
    $this->tab->content->tree->openAll();
    $this->tab->content->selection->selectAll();
    $shown = fn () => array_map(trim(...), MemoryFolders::shown($this->tab->content->tree));
    expect($shown())->toBe(['src', 'a', 'b', 'c', 'd', 'mine']);

    ($this->ask)(new ContentAnswer(Method::RULES));
    ($this->settle)(ContentResult::RULES_SAME, 'src/a', 'c');
    ($this->settle)(ContentResult::IMPORTANT_DIFFERENCES, 'src/b');
    expect($shown())->toBe(['src', 'b', 'd', 'mine']);

    ($this->settle)(ContentResult::RULES_SAME, 'd');
    expect($shown())->toBe(['src', 'b', 'mine'])
        ->and(array_map(fn (Row $row) => $row->name(), $this->tab->content->selection->rows()))->toBe(['src', 'b', 'mine']);
});

it('compares hidden rows when told to', function (bool $includeHidden, array $compared) {
    $this->folders->right['src'] = ['a' => '2', 'b' => '1'];
    $this->workspace->close($this->tab);
    $this->tab = ($this->open)(new Filters(DisplayFilter::DIFFERENCES));
    $this->tab->content->selection->selectAll();
    ($this->ask)(new ContentAnswer(Method::RULES, $includeHidden));

    expect(array_slice($this->pool->held(), 0, 2))->toBe($compared);
})->with([[false, ['src/a']], [true, ['src/a', 'src/b']]]);

it('stops midway: what is finished keeps its result, and no row stays marked', function () {
    $this->tab->content->selection->selectAll();
    ($this->ask)(new ContentAnswer(Method::BINARY));
    ($this->settle)(ContentResult::BINARY_DIFFERENT, 'src/a');

    $this->tab->content->stop();
    $this->loop->turns();
    ($this->settle)(ContentResult::BINARY_DIFFERENT, 'src/b');
    $rows = array_map($this->row, ['src/a', 'src/b', 'c', 'd', 'e', 'f']);

    expect(array_map(fn (Row $row) => $row->status, $rows))->toBe([Status::DIFFERENT, ...array_fill(0, 5, Status::SAME)])
        ->and(array_filter($rows, $this->tab->content->isWorkingOn(...)))->toBe([])
        ->and($this->tab->content->runs[0]->line())->toMatch('/^Stopped after 0\.\d\d seconds\. Compared 1 of 6 items\.$/')
        ->and($this->tab->content->isWorking())->toBeFalse();
});

it('counts what could not be compared, and says of each why', function () {
    $this->tab->content->selection->selectAllFiles();
    ($this->ask)(new ContentAnswer(Method::BINARY));
    ($this->settle)(Outcome::failed('The file could not be opened.'), 'c');
    $run = $this->tab->content->runs[0];
    expect($run->errors())->toBe('1 error');

    ($this->settle)(Outcome::failed('It is gone.'), 'd');
    ($this->settle)(ContentResult::BINARY_SAME, 'e', 'f');

    expect($run->errors())->toBe('2 errors')
        ->and($run->problems(9))->toBe(['d: It is gone.', 'c: The file could not be opened.'])
        ->and($run->problems(1))->toBe(['d: It is gone.'])
        ->and($run->line())->toStartWith('Compared 2 of 4 items. 2 could not be compared.')
        ->and($this->tab->content->noteOn(($this->row)('c')))->toBe("Binary comparison: could not be compared\nThe file could not be opened.");
});

it('says how a result was found, until the row has another', function () {
    $this->tab->content->selection->selectAllFiles();
    expect($this->tab->content->noteOn(($this->row)('c')))->toBeNull();

    ($this->ask)(new ContentAnswer(Method::RULES));
    ($this->settle)(ContentResult::RULES_SAME, 'c');
    ($this->settle)(Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::NOT_TEXT), 'd');
    $note = fn (string $name) => $this->tab->content->noteOn(($this->row)($name));

    expect($note('c'))->toBe('Rules-based comparison: the texts are the same')
        ->and($note('d'))->toBe("Rules-based comparison: the files differ\nCompared by bytes, because a file is not text.");

    $this->tab->content->tree->record(($this->row)('c'), ContentResult::IMPORTANT_DIFFERENCES);
    expect($note('c'))->toBeNull();
});

it('reads selected folders first that are not read', function () {
    $this->tab->content->load($this->folders->tree());
    $tree = $this->tab->content->tree;
    $this->folders->answer($tree, $tree->nextReads(1)[0]);
    $tree->stop();
    $this->tab->content->selection->select(($this->row)('src'));
    ($this->ask)(new ContentAnswer(Method::BINARY));
    $run = $this->tab->content->runs[0];
    expect($run->line())->toBe('Reading the selected folders…')->and($run->remaining())->toBe('');

    $this->folders->finish($tree);
    $this->workspace->touch($this->tab);
    expect($this->pool->held())->toBe(['src/a', 'src/b']);
});

it('has two runs at once, and shows the last ones that ended until another begins', function () {
    $select = fn (string $name) => $this->tab->content->selection->select(($this->row)($name));
    $begin = fn () => $this->contents->start($this->tab, new ContentAnswer(Method::BINARY));
    $select('c');
    $first = $begin();
    $select('d');
    $second = $begin();
    expect($this->tab->content->runs)->toBe([$first, $second]);

    ($this->settle)(ContentResult::BINARY_SAME, 'c');
    expect($this->tab->content->runs)->toBe([$first, $second]);

    $third = $begin();
    expect($this->tab->content->runs)->toBe([$second, $third]);
});

it('gives up a run when its comparison leaves the tab', function (Closure $leave) {
    $folders = $this->tab->content;
    $folders->selection->selectAll();
    ($this->ask)(new ContentAnswer(Method::BINARY));
    $given = count($this->pool->gigs);
    $leave($this->workspace, $this->tab);
    $told = 0;
    $this->workspace->onChange(function (Change $change) use (&$told) {
        $told++;
    });
    ($this->settle)(ContentResult::BINARY_SAME, 'src/a', 'src/b');

    expect($folders->runs[0]->isOver())->toBeTrue()
        ->and($this->pool->gigs)->toHaveCount($given)
        ->and($told)->toBe(0);
})->with([
    'closed' => [fn (Workspace $workspace, Tab $tab) => $workspace->close($tab)],
    'home' => [fn (Workspace $workspace) => $workspace->home()],
    'another folder' => [fn (Workspace $workspace, Tab $tab) => $workspace->changeSession($tab, Session::folders('/left', '/other'))],
]);

it('counts the files in view on each side, or those that are selected there', function () {
    $folders = $this->tab->content;
    $tally = fn () => array_map(fn (Side $side) => [$folders->tallyOn($side)->files, $folders->tallyOn($side)->bytes], Side::cases());
    expect($tally())->toBe([[5, 5], [4, 4]]);

    $folders->selection->select(($this->row)('src'));
    expect($tally())->toBe([[0, 0], [0, 0]]);

    $folders->selection->toggle(($this->row)('c'), Side::LEFT);
    expect($tally())->toBe([[1, 1], [0, 0]]);
});

it('is named after the two folders when both have one name', function (string $left, string $right, ?string $name, string $title) {
    $tab = $this->workspace->start(Session::folders($left, $right)->with(name: $name));

    expect($tab->title())->toBe($title);
})->with([
    ['/old/topside', '/new/topside', null, 'topside'],
    ['/old/topside', '/new/topside', 'Mine', 'Mine'],
    ['/old/a', '/new/b', null, 'a ↔ b'],
    ['', '', null, 'Folder Compare'],
]);
