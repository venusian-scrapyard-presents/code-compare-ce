<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Tree;
use Tests\Fixtures\MemoryFolders;

/**
 * The selected sides of each visible row: `L`, `R`, `LR` or nothing.
 */
function marks(Tree $tree, Selection $selection): array
{
    $marks = [];

    foreach ($tree->visible(0, $tree->visibleCount()) as $row) {
        $marks[] = ($selection->has($row, Side::LEFT) ? 'L' : '').($selection->has($row, Side::RIGHT) ? 'R' : '');
    }

    return $marks;
}

function pairNames(Selection $selection, bool $hidden = false): array
{
    return array_map(fn (Row $row) => $row->relativePath(Side::LEFT), $selection->pairs($hidden));
}

beforeEach(function () {
    $left = ['src' => ['a' => '1', 'b' => '2', 'only' => '1'], 'c' => '1', 'd' => '1', 'link' => '->x'];
    $right = ['src' => ['a' => '1', 'b' => '1'], 'c' => '1', 'd' => '1', 'link' => '->x'];
    $this->folders = new MemoryFolders($left, $right);
    $this->tree = $this->folders->readTree();
    $this->selection = new Selection($this->tree);
    $this->row = fn (string $path) => MemoryFolders::row($this->tree, $path);
});

it('selects one side on a click and both sides on the gutter', function () {
    $this->selection->select(($this->row)('c'), Side::LEFT);
    expect(marks($this->tree, $this->selection))->toBe(['', 'L', '', '']);

    $this->selection->select(($this->row)('d'));
    expect(marks($this->tree, $this->selection))->toBe(['', '', 'LR', ''])
        ->and($this->selection->current())->toBe(($this->row)('d'));
});

it('adds and removes a row and side on a command-click', function () {
    $this->selection->select(($this->row)('c'), Side::LEFT);
    $this->selection->toggle(($this->row)('d'), Side::RIGHT);
    $this->selection->toggle(($this->row)('c'), Side::RIGHT);
    expect(marks($this->tree, $this->selection))->toBe(['', 'LR', 'R', '']);

    $this->selection->toggle(($this->row)('c'), Side::LEFT);
    $this->selection->toggle(($this->row)('d'), Side::RIGHT);
    expect(marks($this->tree, $this->selection))->toBe(['', 'R', '', '']);

    $this->selection->toggle(($this->row)('c'));
    expect(marks($this->tree, $this->selection))->toBe(['', 'LR', '', '']);
});

it('adds the rows a swipe passes to what was selected, from a row that was not', function () {
    $this->selection->select(($this->row)('src'), Side::LEFT);
    $this->selection->toggle(($this->row)('d'), Side::LEFT);
    $this->selection->swipeTo(($this->row)('link'), Side::LEFT);
    expect(marks($this->tree, $this->selection))->toBe(['L', '', 'L', 'L'])
        ->and($this->selection->current())->toBe(($this->row)('link'));

    // A row the swipe has left again is as it was, and one above the group's first is taken in.
    $this->selection->swipeTo(($this->row)('c'), Side::LEFT);
    expect(marks($this->tree, $this->selection))->toBe(['L', 'L', 'L', '']);
});

it('takes the rows a swipe passes out of what was selected, from a row that was', function () {
    $this->selection->selectAll();
    $this->selection->toggle(($this->row)('c'));
    $this->selection->swipeTo(($this->row)('d'));
    expect(marks($this->tree, $this->selection))->toBe(['LR', '', '', 'LR']);

    $this->selection->swipeTo(($this->row)('c'));
    expect(marks($this->tree, $this->selection))->toBe(['LR', '', 'LR', 'LR']);
});

it('adds a group on both sides where its swipe crosses the gutter', function () {
    $this->selection->select(($this->row)('src'), Side::RIGHT);
    $this->selection->toggle(($this->row)('c'), Side::LEFT);
    $this->selection->swipeTo(($this->row)('d'), Side::RIGHT);

    expect(marks($this->tree, $this->selection))->toBe(['R', 'LR', 'LR', '']);
});

it('keeps several groups, each begun beside the others', function () {
    $this->selection->toggle(($this->row)('src'), Side::LEFT);
    $this->selection->toggle(($this->row)('d'), Side::LEFT);
    $this->selection->swipeTo(($this->row)('link'), Side::LEFT);
    expect(marks($this->tree, $this->selection))->toBe(['L', '', 'L', 'L']);

    // A plain range afterwards is the only thing selected.
    $this->selection->extendTo(($this->row)('c'), Side::LEFT);
    expect(marks($this->tree, $this->selection))->toBe(['', 'L', 'L', '']);
});

it('adds a row that cannot be seen beside what is selected, and leaves the rest alone', function () {
    $this->selection->select(($this->row)('c'), Side::LEFT);
    $this->selection->toggle(($this->row)('src/a'), Side::RIGHT);

    expect($this->selection->has(($this->row)('c'), Side::LEFT))->toBeTrue()
        ->and($this->selection->has(($this->row)('src/a'), Side::RIGHT))->toBeTrue();

    $this->selection->swipeTo(($this->row)('d'), Side::RIGHT);
    expect($this->selection->has(($this->row)('c'), Side::LEFT))->toBeTrue()
        ->and($this->selection->has(($this->row)('src/a'), Side::RIGHT))->toBeTrue();
});

it('extends from where the selection began, in either direction', function () {
    $this->selection->select(($this->row)('c'), Side::LEFT);
    $this->selection->extendTo(($this->row)('link'), Side::LEFT);
    expect(marks($this->tree, $this->selection))->toBe(['', 'L', 'L', 'L']);

    $this->selection->extendTo(($this->row)('src'), Side::LEFT);
    expect(marks($this->tree, $this->selection))->toBe(['L', 'L', '', ''])
        ->and($this->selection->current())->toBe(($this->row)('src'));
});

it('selects both sides when a range crosses the gutter', function () {
    $this->selection->select(($this->row)('c'), Side::LEFT);
    $this->selection->extendTo(($this->row)('d'), Side::RIGHT);

    expect(marks($this->tree, $this->selection))->toBe(['', 'LR', 'LR', '']);
});

it('selects the row itself when there is nothing visible to extend from', function () {
    $this->selection->extendTo(($this->row)('d'), Side::LEFT);

    expect(marks($this->tree, $this->selection))->toBe(['', '', 'L', '']);
});

it('selects every visible row, or every visible file', function () {
    $this->tree->open(($this->row)('src'));

    $this->selection->selectAll();
    expect(marks($this->tree, $this->selection))->toBe(array_fill(0, 7, 'LR'));

    $this->selection->selectAllFiles();
    expect(marks($this->tree, $this->selection))->toBe(['', 'LR', 'LR', 'LR', 'LR', 'LR', 'LR']);
});

it('does not select the rows inside a closed folder themselves', function () {
    $this->selection->selectAll();

    expect($this->selection->has(($this->row)('src/a')))->toBeFalse()
        ->and($this->selection->rows())->toHaveCount(4);
});

it('inverts each side of every visible row', function () {
    $this->selection->select(($this->row)('c'));
    $this->selection->toggle(($this->row)('d'), Side::LEFT);
    $this->selection->invert();

    expect(marks($this->tree, $this->selection))->toBe(['LR', '', 'R', 'LR']);
});

it('limits the selection to one side', function () {
    $this->selection->select(($this->row)('c'), Side::RIGHT);
    $this->selection->toggle(($this->row)('d'));
    $this->selection->limitTo(Side::LEFT);

    expect(marks($this->tree, $this->selection))->toBe(['', 'L', 'L', '']);
});

it('acts on the pairs beneath a selected folder, each once', function () {
    $this->tree->open(($this->row)('src'));
    $this->selection->select(($this->row)('src'), Side::RIGHT);
    $this->selection->toggle(($this->row)('src/a'), Side::LEFT);
    $this->selection->toggle(($this->row)('d'));

    expect(pairNames($this->selection))->toBe(['src/a', 'src/b', 'd']);
});

it('leaves out links and files on one side, which have no contents to compare', function () {
    $this->selection->selectAll();

    expect(pairNames($this->selection))->toBe(['src/a', 'src/b', 'c', 'd']);
});

it('leaves out hidden rows unless they are asked for', function () {
    $this->selection->selectAll();
    $this->tree->applyFilters(new Filters(DisplayFilter::DIFFERENCES));

    expect(pairNames($this->selection))->toBe(['src/b'])
        ->and(pairNames($this->selection, hidden: true))->toBe(['src/a', 'src/b', 'c', 'd']);
});

it('names the selected folders that must be read before their pairs are known', function () {
    $folders = new MemoryFolders(
        ['a' => ['deep' => ['x' => '1']], 'only' => ['y' => '1']],
        ['a' => ['deep' => ['x' => '1']]],
    );
    $tree = $folders->readTree(new Settings(scanInBackground: false));
    $selection = new Selection($tree);
    $selection->selectAll();

    expect($selection->unreadFolders())->toBe([MemoryFolders::row($tree, 'a')])
        ->and($selection->pairs())->toBe([]);

    $tree->read($selection->unreadFolders());
    $folders->finish($tree);

    expect($selection->unreadFolders())->toBe([])
        ->and(pairNames($selection))->toBe(['a/deep/x']);
});

it('forgets rows that a refresh removed', function () {
    $this->selection->selectAll();
    unset($this->folders->left['c'], $this->folders->right['c']);
    $this->tree->refresh();
    $this->folders->finish($this->tree);

    expect($this->selection->rows())->toHaveCount(3)
        ->and(pairNames($this->selection))->toBe(['src/a', 'src/b', 'd']);

    $this->selection->clear();
    expect($this->selection->isEmpty())->toBeTrue();
});

it('gives the same rows again until something changes, and other ones after each change', function () {
    $this->selection->selectAll();
    $all = $this->selection->rows();
    expect($this->selection->rows())->toBe($all)->toHaveCount(4);

    $this->selection->toggle(($this->row)('c'));
    expect($this->selection->rows())->toHaveCount(3)->not->toContain(($this->row)('c'));

    $this->selection->limitTo(Side::LEFT);
    expect($this->selection->rows())->toHaveCount(3);

    $this->selection->invert();
    expect($this->selection->rows())->toHaveCount(4);

    $this->selection->select(($this->row)('d'));
    expect($this->selection->rows())->toBe([($this->row)('d')]);

    $this->selection->clear();
    expect($this->selection->rows())->toBe([])->and($this->selection->isEmpty())->toBeTrue();
});

it('no longer gives a row that has left the tree, though nothing was selected since', function () {
    $this->selection->selectAll();
    expect($this->selection->rows())->toHaveCount(4);

    $this->folders->left = ['src' => ['a' => '1'], 'c' => '1'];
    $this->folders->right = ['src' => ['a' => '1'], 'c' => '1'];
    $this->tree->refresh();
    $this->folders->finish($this->tree);

    expect(array_map(fn (Row $row) => $row->name(), $this->selection->rows()))->toBe(['src', 'c'])
        ->and($this->selection->isEmpty())->toBeFalse();
});

it('is empty once every selected row has left the tree', function () {
    $this->selection->select(($this->row)('d'));

    $this->folders->left = ['c' => '1'];
    $this->folders->right = ['c' => '1'];
    $this->tree->refresh();
    $this->folders->finish($this->tree);

    expect($this->selection->isEmpty())->toBeTrue();
});
