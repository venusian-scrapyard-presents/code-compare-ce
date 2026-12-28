<?php

use App\Folders\Deletion\Item;
use App\Folders\Deletion\Plan;
use App\Folders\DisplayFilter;
use App\Folders\EntryKind;
use App\Folders\Filters;
use App\Folders\NameFilter;
use App\Folders\ReadError;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use Tests\Fixtures\MemoryFolders;

beforeEach(function () {
    $this->read = function (array $left, array $right, ?Filters $filters = null, bool $opens = true): void {
        $this->folders = new MemoryFolders($left, $right);
        $this->tree = $this->folders->readTree(null, $filters);

        if ($opens) {
            $this->tree->openAll();
            $this->folders->finish($this->tree);
        }

        $this->selection = new Selection($this->tree);
    };
    $this->row = fn (string $name): Row => MemoryFolders::row($this->tree, $name);
    $this->plan = function (array $sides = [Side::LEFT], bool $includeHidden = false): Plan {
        $plan = new Plan($this->tree, $this->selection, $sides, $includeHidden);
        expect($plan->advance(PHP_INT_MAX))->toBeTrue();

        return $plan;
    };

    // Each item as its side's letter and its path, a folder that goes whole with what is inside it.
    $this->items = function (array $items): array {
        return array_map(fn (Item $item) => $item->side->name[0].':'.$item->path
            .($item->kind === EntryKind::FOLDER ? '/['.implode(' ', ($this->items)($item->inside)).']' : '')
            .(is_null($item->problem) ? '' : ' !'), $items);
    };
});

it('deletes the selected files on the side they are selected on', function () {
    ($this->read)(['src' => ['a' => '10', 'b' => '20'], 'c' => '40'], ['src' => ['a' => '11'], 'c' => '40']);
    $this->selection->select(($this->row)('src/a'), Side::LEFT);
    $this->selection->toggle(($this->row)('c'), Side::LEFT);
    $plan = ($this->plan)([Side::LEFT, Side::RIGHT]);

    expect(($this->items)($plan->items))->toBe(['L:src/a', 'L:c'])
        ->and([$plan->files(Side::LEFT), $plan->folders(Side::LEFT), $plan->bytes(Side::LEFT)])->toBe([2, 0, 50])
        ->and([$plan->files(Side::RIGHT), $plan->folders(Side::RIGHT), $plan->bytes(Side::RIGHT)])->toBe([0, 0, 0])
        ->and($plan->count)->toBe(2)
        ->and($plan->isEmpty())->toBeFalse();
});

it('deletes on both sides what is selected on both, the left side first', function () {
    ($this->read)(['a' => '1', 'only' => '2'], ['a' => '3']);
    $this->selection->selectAll();
    $plan = ($this->plan)([Side::LEFT, Side::RIGHT]);

    expect(($this->items)($plan->items))->toBe(['L:a', 'L:only', 'R:a'])
        ->and([$plan->bytes(Side::LEFT), $plan->bytes(Side::RIGHT)])->toBe([3, 3]);
});

it('leaves a side alone that it is not told to delete on', function () {
    ($this->read)(['a' => '1'], ['a' => '3']);
    $this->selection->selectAll();

    expect(($this->items)(($this->plan)([Side::RIGHT])->items))->toBe(['R:a'])
        ->and(($this->plan)([])->isEmpty())->toBeTrue();
});

it('deletes a selected folder whole, with every folder after what is in it', function () {
    ($this->read)(['src' => ['deep' => ['a' => '1', 'empty' => []], 'b' => '2']], [], opens: false);
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $this->tree->read([($this->row)('src')]);
    $this->folders->finish($this->tree);
    $this->tree->read([($this->row)('src/deep')]);
    $this->folders->finish($this->tree);
    $this->tree->read([($this->row)('src/deep/empty')]);
    $this->folders->finish($this->tree);
    $plan = ($this->plan)();

    expect(($this->items)($plan->items))->toBe(['L:src/[L:src/deep/[L:src/deep/empty/[] L:src/deep/a] L:src/b]'])
        ->and([$plan->files(Side::LEFT), $plan->folders(Side::LEFT), $plan->bytes(Side::LEFT)])->toBe([2, 3, 3])
        ->and($plan->count)->toBe(5)
        ->and(array_map(fn (Item $item) => $item->path, $plan->items[0]->each()))->toBe(['src/deep/empty', 'src/deep/a', 'src/deep', 'src/b', 'src']);
});

it('means only the selected rows of an open folder that is selected with them', function () {
    ($this->read)(['src' => ['a' => '1', 'b' => '2', 'deep' => ['x' => '4']]], []);
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $this->selection->toggle(($this->row)('src/b'), Side::LEFT);
    $plan = ($this->plan)();

    // The folder keeps what was not selected in it, and so it stays.
    expect(($this->items)($plan->items))->toBe(['L:src/b'])
        ->and([$plan->files(Side::LEFT), $plan->folders(Side::LEFT)])->toBe([1, 0]);
});

it('deletes an open folder whole when everything in it is selected with it', function () {
    ($this->read)(['src' => ['a' => '1', 'deep' => ['x' => '4']], 'c' => '1'], []);
    $this->selection->selectAll();

    expect(($this->items)(($this->plan)()->items))->toBe(['L:src/[L:src/deep/[L:src/deep/x] L:src/a]', 'L:c']);
});

it('stands a closed folder for all that is in it, though rows in it were selected before', function () {
    ($this->read)(['src' => ['a' => '1', 'b' => '2']], []);
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $this->selection->toggle(($this->row)('src/b'), Side::LEFT);
    $this->tree->close(($this->row)('src'));

    expect(($this->items)(($this->plan)()->items))->toBe(['L:src/[L:src/a L:src/b]']);
});

it('keeps a folder that holds something on that side which is not deleted', function () {
    ($this->read)(['src' => ['a' => '1', 'b' => '2']], ['src' => ['a' => '1']]);
    $this->selection->select(($this->row)('src/a'), Side::LEFT);
    $this->selection->toggle(($this->row)('src/b'), Side::LEFT);
    $this->selection->toggle(($this->row)('src'), Side::RIGHT);
    $plan = ($this->plan)([Side::LEFT, Side::RIGHT]);

    // On the left the folder itself is not selected. On the right it is, and all it holds there goes.
    expect(($this->items)($plan->items))->toBe(['L:src/a', 'L:src/b', 'R:src/[R:src/a]']);
});

it('leaves out what the filters hide beneath a selected folder, says so, and keeps the folder', function () {
    ($this->read)(
        ['src' => ['same' => '1', 'new' => '2'], 'lib' => ['x.log' => '1', 'y' => '1']],
        ['src' => ['same' => '1'], 'lib' => ['y' => '2']],
        new Filters(DisplayFilter::DIFFERENCES, NameFilter::parse('-*.log')),
    );
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $this->selection->toggle(($this->row)('lib'), Side::LEFT);
    $this->tree->close(($this->row)('src'));
    $this->tree->close(($this->row)('lib'));
    $plan = ($this->plan)();

    expect(($this->items)($plan->items))->toBe(['L:lib/y', 'L:src/new'])
        ->and($plan->hasHidden)->toBeTrue();

    $all = ($this->plan)(includeHidden: true);

    expect(($this->items)($all->items))->toBe(['L:lib/[L:lib/x.log L:lib/y]', 'L:src/[L:src/new L:src/same]'])
        ->and($all->hasHidden)->toBeTrue();
});

it('says nothing of hidden rows that are in no selected folder', function () {
    ($this->read)(['same' => '1', 'new' => '2'], ['same' => '1'], new Filters(DisplayFilter::DIFFERENCES));
    $this->selection->selectAll();

    expect(($this->plan)()->hasHidden)->toBeFalse();
});

it('lets the file the Finder keeps in a folder go with the folder, and keeps no folder for it', function () {
    ($this->read)(['src' => ['.DS_Store' => '6', 'a' => '1']], []);
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $this->tree->close(($this->row)('src'));
    $plan = ($this->plan)();

    expect(($this->items)($plan->items))->toBe(['L:src/[L:src/a]'])
        ->and($plan->hasHidden)->toBeFalse();
});

it('deletes a link as a link, also where the comparison follows it', function () {
    ($this->read)(['to' => '->elsewhere', 'a' => '1'], []);
    $this->selection->selectAll();
    $plan = ($this->plan)();

    expect(array_map(fn (Item $item) => [$item->path, $item->kind], $plan->items))->toContain(['to', EntryKind::LINK])
        ->and($plan->bytes(Side::LEFT))->toBe(1);
});

it('asks for the selected folders that are not read, and deletes none of them before', function () {
    ($this->read)(['src' => ['a' => '1']], [], opens: false);
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $plan = ($this->plan)();

    expect($plan->unread)->toBe([($this->row)('src')])
        ->and($plan->isEmpty())->toBeTrue();
});

it('does not delete a folder that could not be read, and gives the reason', function () {
    ($this->read)(['locked' => ReadError::NOT_READABLE, 'a' => '1'], []);
    $this->selection->selectAll();
    $plan = ($this->plan)();
    $locked = array_find($plan->items, fn (Item $item) => $item->path === 'locked');

    expect($locked->problem)->toBe(ReadError::NOT_READABLE->value)
        ->and($locked->inside)->toBe([]);
});

it('goes on for some rows at a time and comes to the same plan', function () {
    ($this->read)(['src' => ['deep' => ['a' => '1', 'b' => '1'], 'c' => '2'], 'd' => '3'], ['d' => '3']);
    $this->selection->selectAll();
    $whole = ($this->items)(($this->plan)([Side::LEFT, Side::RIGHT])->items);

    $plan = new Plan($this->tree, $this->selection, [Side::LEFT, Side::RIGHT]);
    $turns = 0;

    while (! $plan->advance(1)) {
        $turns++;
    }

    expect(($this->items)($plan->items))->toBe($whole)
        ->and($turns)->toBeGreaterThan(4);
});

it('goes by the selection as it was when the plan was made', function () {
    ($this->read)(['a' => '1', 'b' => '1'], []);
    $this->selection->select(($this->row)('a'), Side::LEFT);
    $plan = new Plan($this->tree, $this->selection, [Side::LEFT]);
    $this->selection->selectAll();
    $plan->advance(PHP_INT_MAX);

    expect(($this->items)($plan->items))->toBe(['L:a']);
});
