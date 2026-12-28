<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Selection;
use App\Folders\SelectionCount;
use App\Folders\Side;
use Tests\Fixtures\MemoryFolders;

beforeEach(function () {
    $this->folders = new MemoryFolders(
        ['src' => ['deep' => ['a' => '10', '.DS_Store' => '5'], 'b' => '20'], 'c' => '40', 'mine' => ['d' => '80']],
        ['src' => ['deep' => ['a' => '10'], 'b' => '21'], 'c' => '40'],
    );
    $this->count = function (Selection $selection, bool $includeHidden = false): SelectionCount {
        $count = new SelectionCount($this->tree, $selection, $includeHidden);
        expect($count->advance(PHP_INT_MAX))->toBeTrue();

        return $count;
    };
});

it('counts the selected rows and all that is beneath selected folders, on each side', function () {
    $this->tree = $this->folders->readTree();
    $selection = new Selection($this->tree);
    $selection->select(MemoryFolders::row($this->tree, 'src'), Side::LEFT);
    $count = ($this->count)($selection);

    expect([$count->files, $count->folders, $count->bytes])->toBe([[2, 2], [2, 2], [30, 31]])
        ->and($count->hasHidden)->toBeTrue()
        ->and($count->unread)->toBe([]);

    $selection->select(MemoryFolders::row($this->tree, 'c'));
    $count = ($this->count)($selection);
    expect([$count->files, $count->folders, $count->bytes])->toBe([[1, 1], [0, 0], [40, 40]])
        ->and($count->hasHidden)->toBeFalse();
});

it('counts a row once that is selected itself and through its folder', function () {
    $this->tree = $this->folders->readTree();
    $this->tree->openAll();
    $selection = new Selection($this->tree);
    $selection->select(MemoryFolders::row($this->tree, 'src'));
    $selection->toggle(MemoryFolders::row($this->tree, 'src/b'));

    expect(($this->count)($selection)->files)->toBe([2, 2]);
});

it('counts a file selected in an open folder that is not', function () {
    $this->tree = $this->folders->readTree();
    $this->tree->openAll();
    $selection = new Selection($this->tree);
    $selection->select(MemoryFolders::row($this->tree, 'src/b'));
    $count = ($this->count)($selection);

    expect([$count->files, $count->folders])->toBe([[1, 1], [0, 0]]);
});

it('counts what the filters hide only when told to, and says in both cases that there is some', function () {
    $this->tree = $this->folders->readTree(filters: new Filters(DisplayFilter::DIFFERENCES));
    $selection = new Selection($this->tree);
    $selection->select(MemoryFolders::row($this->tree, 'src'));

    $shown = ($this->count)($selection);
    $all = ($this->count)($selection, true);
    expect([$shown->files, $shown->folders, $shown->hasHidden])->toBe([[1, 1], [1, 1], true])
        ->and([$all->files, $all->folders, $all->hasHidden])->toBe([[3, 2], [2, 2], true]);
});

it('names the selected folders that are not read, on one side only too', function () {
    $this->tree = $this->folders->readTree();
    $selection = new Selection($this->tree);
    $selection->selectAll();
    $count = ($this->count)($selection);

    // A folder at the top that only one side has is not read by itself.
    expect($count->unread)->toBe([MemoryFolders::row($this->tree, 'mine')])
        ->and([$count->files, $count->folders])->toBe([[3, 3], [3, 2]]);
});

it('goes on where it was, a few rows at a time', function () {
    $this->tree = $this->folders->readTree();
    $selection = new Selection($this->tree);
    $selection->selectAll();
    $count = new SelectionCount($this->tree, $selection);
    $seen = [];

    for ($turns = 1; ! $count->advance(1); $turns++) {
        $seen[] = array_sum($count->files) + array_sum($count->folders);
    }

    $sorted = $seen;
    sort($sorted);
    expect($seen)->toBe($sorted)
        ->and($turns)->toBeGreaterThan(5)
        ->and($count->files)->toBe([3, 3]);
});
