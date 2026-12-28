<?php

use App\Text\Viewing\RowPlace;
use App\Text\Viewing\VisibleRows;
use Tests\Fixtures\EditedPairs;

// Rows 0 to 11: 3 differs, 4 only by whitespace, and 9 is on the right only. The others are the same.
beforeEach(function () {
    $this->comparison = EditedPairs::aligned([
        'a|a', 'b|b', 'c|c', 'd|D', 'e e|e  e', 'f|f', 'g|g', 'h|h', 'i|i', '~|new', 'k|k', 'l|l',
    ])->comparison;
    $this->of = fn (mixed ...$with) => VisibleRows::of($this->comparison, ...$with);

    // Each thing in the list as its row, or as a bar with the rows it hides.
    $this->places = fn (array $places) => array_map(
        fn (RowPlace $place) => is_null($place->bar) ? $place->row : "{$place->bar->from}+{$place->bar->count}",
        $places,
    );
    $this->shown = fn (VisibleRows $rows) => ($this->places)($rows->between(0.0, 100.0));
});

it('shows every row, without bars', function () {
    $rows = ($this->of)(differences: true, same: true);

    expect(($this->shown)($rows))->toBe(range(0, 11))
        ->and($rows->count())->toBe(12)
        ->and($rows->height())->toBe(12.0)
        ->and($rows->topOf(7))->toBe(7.0);
});

it('shows the differences, with a bar for the rows between', function () {
    $rows = ($this->of)(differences: true, same: false);

    expect(($this->shown)($rows))->toBe(['0+3', 3, 4, '5+4', 9, '10+2'])
        ->and($rows->count())->toBe(3)
        ->and($rows->height())->toBe(4.5)
        ->and($rows->topOf(9))->toBe(3.0)
        ->and($rows->topOf(5))->toBeNull()
        ->and($rows->has(4))->toBeTrue()
        ->and($rows->has(10))->toBeFalse();
});

it('counts an unimportant difference as the same when those are ignored', function () {
    expect(($this->shown)(($this->of)(differences: true, same: false, ignoringUnimportant: true)))->toBe(['0+3', 3, '4+5', 9, '10+2'])
        ->and(($this->shown)(($this->of)(differences: false, same: true, ignoringUnimportant: true)))->toBe([0, 1, 2, '3+1', 4, 5, 6, 7, 8, '9+1', 10, 11]);
});

it('shows some rows around each difference', function () {
    expect(($this->shown)(($this->of)(differences: true, same: false, context: 1)))->toBe(['0+2', 2, 3, 4, 5, '6+2', 8, 9, 10, '11+1'])
        ->and(($this->shown)(($this->of)(differences: true, same: false, context: 3)))->toBe(range(0, 11));
});

it('shows nothing but a bar', function () {
    $rows = ($this->of)(differences: false, same: false);

    expect(($this->shown)($rows))->toBe(['0+12'])
        ->and($rows->count())->toBe(0)
        ->and($rows->height())->toBe(0.5)
        ->and($rows->nearest(4))->toBeNull()
        ->and($rows->rowNear(0.2))->toBeNull()
        ->and($rows->step(4, 1))->toBeNull()
        ->and($rows->rows())->toBe([]);
});

it('shows the rows of a bar that was opened, under it', function () {
    $rows = ($this->of)(differences: true, same: false, opened: [5]);

    expect(($this->shown)($rows))->toBe(['0+3', 3, 4, '5+4', 5, 6, 7, 8, 9, '10+2'])
        ->and($rows->topOf(5))->toBe(3.0)
        ->and($rows->barOf(6)->isOpen)->toBeTrue()
        ->and($rows->barOf(11)->isOpen)->toBeFalse()
        ->and($rows->barOf(3))->toBeNull()
        ->and($rows->step(4, 1))->toBe(5);
});

it('says what is at a height', function () {
    $rows = ($this->of)(differences: true, same: false);

    expect($rows->at(0.4)->bar->from)->toBe(0)
        ->and($rows->at(0.5)->row)->toBe(3)
        ->and($rows->at(2.4))->toEqual(new RowPlace(4, 1.5))
        ->and($rows->at(3.9)->row)->toBe(9)
        ->and($rows->at(4.5))->toBeNull()
        ->and($rows->at(-0.1))->toBeNull();
});

it('gives only what is between two heights', function () {
    $rows = ($this->of)(differences: true, same: false);

    expect(($this->places)($rows->between(1.6, 3.2)))->toBe([4, '5+4', 9])
        ->and($rows->between(9.0, 12.0))->toBe([])
        ->and($rows->between(-3.0, 0.0))->toBe([]);
});

it('finds the nearest row that is shown, above before below', function () {
    $rows = ($this->of)(differences: true, same: false);

    expect(array_map($rows->nearest(...), [0, 3, 7, 9, 11]))->toBe([3, 3, 4, 9, 9])
        ->and($rows->rowNear(-5.0))->toBe(3)
        ->and($rows->rowNear(2.6))->toBe(4)
        ->and($rows->rowNear(50.0))->toBe(9);
});

it('steps over bars, and no further than the ends', function () {
    $rows = ($this->of)(differences: true, same: false);

    expect($rows->step(3, 1))->toBe(4)
        ->and($rows->step(4, 1))->toBe(9)
        ->and($rows->step(9, -1))->toBe(4)
        ->and($rows->step(3, -1))->toBe(3)
        ->and($rows->step(3, 100))->toBe(9);
});

it('lists the shown rows of a range', function () {
    $rows = ($this->of)(differences: true, same: false);

    expect($rows->rows(4, 9))->toBe([4, 9])
        ->and($rows->rows())->toBe([3, 4, 9]);
});
