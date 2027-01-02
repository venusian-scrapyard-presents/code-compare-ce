<?php

use App\Folders\Deletion\Item as DeletionItem;
use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\NameFilter;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Sync\Direction;
use App\Folders\Sync\Plan;
use App\Folders\Transfers\Item;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\TwoFolders;

beforeEach(function () {
    $this->folders = new TwoFolders;

    foreach (['left' => ['newer.txt' => 9000, 'older.txt' => 1000], 'right' => ['newer.txt' => 1000, 'older.txt' => 9000]] as $side => $files) {
        foreach ($files as $name => $time) {
            $this->folders->write("{$side}/src/{$name}", 'text', $time);
        }

        $this->folders->write("{$side}/src/same.txt", 'same', 1000);
        $this->folders->write("{$side}/src/differs.txt", $side, 1000);
        $this->folders->write("{$side}/only-{$side}/a.txt", 'one', 1000);
        $this->folders->write("{$side}/src/mine-{$side}.txt", 'one', 1000);
    }

    $this->plan = function (Direction $direction, ?array $rows = null, ?Filters $filters = null): Plan {
        $this->tree = $this->folders->tree(filters: $filters);
        $this->tree->read($this->tree->root->children);
        $this->folders->readOn($this->tree);
        $selection = new Selection($this->tree);
        is_null($rows) ? $selection->selectAll() : array_map(fn (string $row) => $selection->toggle(MemoryFolders::row($this->tree, $row)), $rows);
        $plan = new Plan($this->tree, $selection, $direction);

        while (! $plan->advance(3));

        return $plan;
    };

    // What is copied to each side, and what is deleted.
    $this->does = function (Plan $plan): array {
        $names = fn (array $items) => array_map(fn (Item|DeletionItem $item) => $item instanceof Item ? $item->from : $item->path, $items);

        return [$names($plan->copies[Side::RIGHT->value]->items), $names($plan->copies[Side::LEFT->value]->items), $names($plan->deletions->items)];
    };
});

afterEach(fn () => $this->folders->remove());

it('copies and deletes what each direction calls for', function (Direction $direction, array $toRight, array $toLeft, array $deleted) {
    $does = ($this->does)(($this->plan)($direction));

    expect($does[0])->toEqualCanonicalizing($toRight)->and($does[1])->toEqualCanonicalizing($toLeft)->and($does[2])->toEqualCanonicalizing($deleted);
})->with([
    'update right' => [Direction::UPDATE_RIGHT, ['only-left', 'only-left/a.txt', 'src/newer.txt', 'src/mine-left.txt'], [], []],
    'update left' => [Direction::UPDATE_LEFT, [], ['only-right', 'only-right/a.txt', 'src/older.txt', 'src/mine-right.txt'], []],
    'update both' => [Direction::UPDATE_BOTH, ['only-left', 'only-left/a.txt', 'src/newer.txt', 'src/mine-left.txt'], ['only-right', 'only-right/a.txt', 'src/older.txt', 'src/mine-right.txt'], []],
    'mirror to right' => [Direction::MIRROR_RIGHT, ['only-left', 'only-left/a.txt', 'src/newer.txt', 'src/older.txt', 'src/differs.txt', 'src/mine-left.txt'], [], ['only-right', 'src/mine-right.txt']],
    'mirror to left' => [Direction::MIRROR_LEFT, [], ['only-right', 'only-right/a.txt', 'src/newer.txt', 'src/older.txt', 'src/differs.txt', 'src/mine-right.txt'], ['only-left', 'src/mine-left.txt']],
]);

it('keeps to what is selected', function () {
    expect(($this->does)(($this->plan)(Direction::MIRROR_RIGHT, ['src/differs.txt', 'only-right'])))->toBe([['src/differs.txt'], [], ['only-right']])
        ->and(($this->plan)(Direction::MIRROR_RIGHT, ['src/same.txt'])->isEmpty())->toBeTrue();
});

it('leaves alone what a filter hides, and says that there is some', function () {
    $plan = ($this->plan)(Direction::MIRROR_RIGHT, ['src'], new Filters(names: NameFilter::parse('-mine-right.txt')));
    expect(($this->does)($plan)[2])->toBe([])->and($plan->hasHidden)->toBeTrue();

    $same = ($this->plan)(Direction::MIRROR_RIGHT, filters: new Filters(DisplayFilter::SAME));
    expect($same->isEmpty())->toBeTrue();
});

it('keeps a folder that holds something hidden', function () {
    $this->folders->write('right/only-right/keep.log', 'mine');
    $plan = ($this->plan)(Direction::MIRROR_RIGHT, ['only-right'], new Filters(names: NameFilter::parse('-*.log')));

    expect(($this->does)($plan)[2])->toBe(['only-right/a.txt']);
});

it('leaves alone what the user wants ignored', function () {
    $tree = $this->folders->tree();
    $tree->ignore([MemoryFolders::row($tree, 'src'), MemoryFolders::row($tree, 'only-right')], true);
    $selection = new Selection($tree);
    $selection->selectAll();
    $plan = new Plan($tree, $selection, Direction::MIRROR_RIGHT);

    while (! $plan->advance(100));

    expect(($this->does)($plan)[2])->toBe([])->and(($this->does)($plan)[0])->not->toContain('src/differs.txt');
});

it('asks for the folders that nobody has read', function () {
    $tree = $this->folders->tree();
    $selection = new Selection($tree);
    $selection->selectAll();
    $plan = new Plan($tree, $selection, Direction::UPDATE_BOTH);

    while (! $plan->advance(100));

    expect(array_map(fn ($row) => $row->name(), $plan->unread))->toEqualCanonicalizing(['only-left', 'only-right']);
});

it('never both copies and deletes one thing', function (Direction $direction) {
    foreach (Status::cases() as $status) {
        expect(is_null($direction->copiesTo($status)) || is_null($direction->deletesOn($status)))->toBeTrue();
    }

    expect($direction->copiesTo(Status::SAME))->toBeNull()->and($direction->deletesOn(Status::SAME))->toBeNull()
        ->and($direction->copiesTo(Status::UNKNOWN))->toBeNull()->and($direction->deletesOn(Status::UNKNOWN))->toBeNull();
})->with(Direction::cases());
