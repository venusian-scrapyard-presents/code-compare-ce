<?php

use App\Folders\DisplayFilter;
use App\Folders\EntryKind;
use App\Folders\Filters;
use App\Folders\NameFilter;
use App\Folders\ReadError;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Item;
use App\Folders\Transfers\Plan;
use Tests\Fixtures\MemoryFolders;

beforeEach(function () {
    $this->read = function (array $left, array $right, ?Settings $settings = null, ?Filters $filters = null, bool $caseSensitive = false): void {
        $this->folders = new MemoryFolders($left, $right, $caseSensitive);
        $this->tree = $this->folders->readTree($settings, $filters);
        $this->tree->openAll();
        $this->folders->finish($this->tree);
        $this->selection = new Selection($this->tree);
    };
    $this->row = fn (string $name): Row => MemoryFolders::row($this->tree, $name);
    $this->plan = function (Side $to = Side::RIGHT, bool $includeHidden = false, Action $action = Action::COPY): Plan {
        $plan = new Plan($this->tree, $this->selection, $action, $to, $includeHidden);
        expect($plan->advance(PHP_INT_MAX))->toBeTrue();

        return $plan;
    };
    // Each item as `from > to`, with a star when it replaces a file.
    $this->items = fn (Plan $plan) => array_map(
        fn (Item $item) => $item->from.($item->to === $item->from ? '' : " > {$item->to}").(is_null($item->replaces) ? '' : ' *'),
        $plan->items,
    );
});

it('copies the selected files to the same place on the other side', function () {
    ($this->read)(['src' => ['a' => '10', 'b' => '20'], 'c' => '40'], ['src' => ['a' => '11']]);
    $this->selection->select(($this->row)('src/a'), Side::LEFT);
    $this->selection->toggle(($this->row)('c'), Side::LEFT);
    $plan = ($this->plan)();

    expect(($this->items)($plan))->toBe(['src/a *', 'c'])
        ->and([$plan->files, $plan->folders, $plan->bytes, $plan->replaced, $plan->newer])->toBe([2, 0, 50, 1, 0])
        ->and($plan->isEmpty())->toBeFalse();
});

it('copies everything beneath a selected folder, once each, the folders before what is in them', function () {
    ($this->read)(['src' => ['deep' => ['a' => '1', 'empty' => []], 'b' => '2']], []);
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $this->selection->toggle(($this->row)('src/deep/a'), Side::LEFT);
    $plan = ($this->plan)();

    expect(($this->items)($plan))->toBe(['src', 'src/deep', 'src/deep/empty', 'src/deep/a', 'src/b'])
        ->and([$plan->files, $plan->folders, $plan->bytes])->toBe([2, 3, 3]);
});

it('takes only what is selected on the side it copies from, and is there', function () {
    ($this->read)(['a' => '1', 'b' => '1'], ['a' => '1', 'c' => '1']);
    $this->selection->select(($this->row)('a'), Side::LEFT);
    $this->selection->toggle(($this->row)('b'));
    $this->selection->toggle(($this->row)('c'));

    expect(($this->items)(($this->plan)(Side::RIGHT)))->toBe(['a *', 'b'])
        ->and(($this->items)(($this->plan)(Side::LEFT)))->toBe(['c']);

    $this->selection->select(($this->row)('c'), Side::LEFT);
    expect(($this->plan)()->isEmpty())->toBeTrue();
});

it('counts the files that are replaced, and those of them that are newer, as the rows show it', function () {
    ($this->read)(
        ['older' => '1@1000', 'almost' => '1@1000', 'newer' => '1@5000', 'alone' => '1'],
        ['older' => '1@2000', 'almost' => '1@1002', 'newer' => '1@1000'],
        new Settings(compareTimes: false),
    );
    $this->selection->selectAll();
    $plan = ($this->plan)();
    expect([$plan->files, $plan->replaced, $plan->newer])->toBe([4, 3, 1]);

    $back = ($this->plan)(Side::LEFT);
    expect([$back->files, $back->replaced, $back->newer])->toBe([3, 3, 1]);
});

it('leaves out what the filters hide beneath a folder, says so, and takes it along when told to', function () {
    ($this->read)(
        ['src' => ['.DS_Store' => '5', 'a' => '1', 'same' => '1', 'alike' => ['x' => '1']]],
        ['src' => ['a' => '2', 'same' => '1', 'alike' => ['x' => '1']]],
        filters: new Filters(DisplayFilter::DIFFERENCES),
    );
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $plan = ($this->plan)();
    expect(($this->items)($plan))->toBe(['src', 'src/a *'])
        ->and($plan->hasHidden)->toBeTrue();

    $plan = ($this->plan)(includeHidden: true);
    expect(($this->items)($plan))->toEqualCanonicalizing(['src', 'src/alike', 'src/alike/x *', 'src/.DS_Store', 'src/a *', 'src/same *'])
        ->and($plan->hasHidden)->toBeTrue();

    $this->selection->select(($this->row)('src/a'), Side::LEFT);
    expect(($this->plan)()->hasHidden)->toBeFalse();
});

it('takes a file for hidden that the name filter leaves out on its own side only', function () {
    ($this->read)(
        ['src' => ['a.txt' => '1', 'b.txt' => '1']],
        ['src' => ['a.php' => '1', 'b.txt' => '1']],
        new Settings(ignoreExtensions: true),
        new Filters(names: NameFilter::parse('-a.txt')),
    );
    $this->selection->select(($this->row)('src'));

    expect(($this->items)(($this->plan)()))->toBe(['src', 'src/b.txt *'])
        ->and(($this->plan)()->hasHidden)->toBeTrue();
});

it('names the folders that must be read first', function () {
    // A folder of the top level that one side has alone is not read by itself.
    $folders = new MemoryFolders(['mine' => ['deep' => ['a' => '1']]], ['theirs' => ['b' => '1']]);
    $this->tree = $folders->readTree();
    $this->selection = new Selection($this->tree);
    $this->selection->selectAll();
    expect(($this->plan)()->unread)->toBe([($this->row)('mine')]);

    $this->tree->read([($this->row)('mine')]);
    $folders->finish($this->tree);
    expect(($this->plan)()->unread)->toBe([])
        ->and(($this->items)(($this->plan)()))->toBe(['mine', 'mine/deep', 'mine/deep/a']);
});

it('goes to the name that the other side of a pair has', function () {
    ($this->read)(['Src' => ['Readme' => '1', 'new' => '1']], ['src' => ['README' => '1']]);
    $this->selection->selectAll();

    expect(($this->items)(($this->plan)()))->toBe(['Src > src', 'Src/new > src/new', 'Src/Readme > src/README *'])
        ->and(($this->items)(($this->plan)(Side::LEFT)))->toBe(['src > Src', 'src/README > Src/Readme *']);
});

it('keeps the name of a file that is paired without its extension, and replaces nothing', function () {
    ($this->read)(['a.txt' => '1'], ['a.md' => '1'], new Settings(ignoreExtensions: true));
    $this->selection->selectAll();
    $plan = ($this->plan)();

    expect(($this->items)($plan))->toBe(['a.txt'])->and($plan->replaced)->toBe(0);
});

it('takes a link as a link, also one that the comparison follows', function () {
    ($this->read)(['link' => '->away', 'a' => '1'], ['link' => '->other']);
    $this->selection->selectAll();
    $plan = ($this->plan)();

    expect(array_map(fn (Item $item) => $item->kind, $plan->items))->toEqualCanonicalizing([EntryKind::FILE, EntryKind::LINK])
        ->and([$plan->files, $plan->replaced])->toBe([2, 1]);
});

it('knows beforehand of a folder that could not be read', function () {
    ($this->read)(['shut' => ReadError::NOT_READABLE, 'a' => '1'], ['shut' => ['x' => '1']]);
    $this->selection->selectAll();
    $problems = array_filter(array_map(fn (Item $item) => $item->problem, ($this->plan)()->items));
    expect(array_values($problems))->toBe(['The folder could not be opened.']);

    $problems = array_filter(array_map(fn (Item $item) => $item->problem, ($this->plan)(Side::LEFT)->items));
    expect(array_values($problems))->toBe(['On the other side: The folder could not be opened.']);
});

it('is made some rows at a time', function () {
    ($this->read)(['src' => ['a' => '1', 'b' => '1'], 'c' => '1'], []);
    $this->selection->selectAll();
    $plan = new Plan($this->tree, $this->selection, Action::MOVE, Side::RIGHT);
    $turns = 1;

    while (! $plan->advance(1)) {
        $turns++;
    }

    expect($turns)->toBeGreaterThan(3)
        ->and(($this->items)($plan))->toBe(['src', 'src/a', 'src/b', 'c']);
});
