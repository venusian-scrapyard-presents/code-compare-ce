<?php

use App\Text\Side;
use App\Text\Viewing\Selection;
use App\Text\Viewing\VisibleRows;
use Tests\Fixtures\EditedPairs;

beforeEach(function () {
    $this->selection = new Selection;
    $this->all = VisibleRows::all(20);
});

it('has a caret and nothing selected', function () {
    $this->selection->place(Side::RIGHT, 4, 7);

    expect([$this->selection->side, $this->selection->row, $this->selection->offset])->toBe([Side::RIGHT, 4, 7])
        ->and($this->selection->isEmpty())->toBeTrue()
        ->and($this->selection->partOf(Side::RIGHT, 4))->toBeNull()
        ->and($this->selection->rows($this->all))->toBe([])
        ->and($this->selection->ends())->toBe([[4, 7], [4, 7]]);
});

it('selects the characters between the anchor and the caret, whichever is first', function () {
    $this->selection->place(Side::LEFT, 6, 3);
    $this->selection->extendTo(4, 5);

    expect($this->selection->ends())->toBe([[4, 5], [6, 3]])
        ->and($this->selection->partOf(Side::LEFT, 4))->toBe([5, null])
        ->and($this->selection->partOf(Side::LEFT, 5))->toBe([0, null])
        ->and($this->selection->partOf(Side::LEFT, 6))->toBe([0, 3])
        ->and($this->selection->partOf(Side::LEFT, 7))->toBeNull()
        ->and($this->selection->partOf(Side::RIGHT, 5))->toBeNull()
        ->and($this->selection->rows($this->all))->toBe([4, 5, 6]);

    // The anchor stays when the caret goes to the other side of it.
    $this->selection->extendTo(6, 9);
    expect($this->selection->ends())->toBe([[6, 3], [6, 9]]);
});

it('leaves out a row that the selection only reaches the start of', function () {
    $this->selection->select(Side::LEFT, 2, 1, 5, 0);

    expect($this->selection->rows($this->all))->toBe([2, 3, 4]);
});

it('tells whether a place is in it', function () {
    $this->selection->select(Side::LEFT, 2, 4, 2, 8);

    expect($this->selection->covers(Side::LEFT, 2, 4))->toBeTrue()
        ->and($this->selection->covers(Side::LEFT, 2, 9))->toBeFalse()
        ->and($this->selection->covers(Side::RIGHT, 2, 5))->toBeFalse();
});

it('selects whole rows and extends them from where they began', function () {
    $this->selection->selectRows(Side::LEFT, [5]);
    $this->selection->extendRows([5, 6, 7]);
    expect($this->selection->isOfRows())->toBeTrue()
        ->and($this->selection->rows($this->all))->toBe([5, 6, 7])
        ->and($this->selection->row)->toBe(7);

    $this->selection->extendRows([5, 4]);
    expect($this->selection->rows($this->all))->toBe([4, 5])
        ->and($this->selection->row)->toBe(4)
        ->and($this->selection->anchorRow())->toBe(5)
        ->and($this->selection->partOf(Side::LEFT, 4))->toBe([0, null]);
});

it('has several groups of rows', function () {
    $this->selection->selectRows(Side::LEFT, [1, 2]);
    $this->selection->toggleRow(Side::LEFT, 8);
    $this->selection->extendRows([8, 9]);
    expect($this->selection->rows($this->all))->toBe([1, 2, 8, 9]);

    $this->selection->toggleRow(Side::LEFT, 2);
    expect($this->selection->rows($this->all))->toBe([1, 8, 9]);

    // A row on the other side begins anew.
    $this->selection->toggleRow(Side::RIGHT, 3);
    expect($this->selection->rows($this->all))->toBe([3])
        ->and($this->selection->side)->toBe(Side::RIGHT);
});

it('goes back to characters when the caret is placed', function () {
    $this->selection->selectRows(Side::LEFT, [1, 2]);
    $this->selection->place(Side::LEFT, 3, 1);

    expect($this->selection->isOfRows())->toBeFalse()
        ->and($this->selection->isEmpty())->toBeTrue();
});

it('leaves out rows a filter hides', function () {
    $comparison = EditedPairs::aligned(['a|a', 'b|B', 'c|c', 'd|D'])->comparison;
    $shown = VisibleRows::of($comparison, differences: true, same: false);

    $this->selection->select(Side::LEFT, 0, 0, 3, 1);
    expect($this->selection->rows($shown))->toBe([1, 3]);

    $this->selection->selectRows(Side::LEFT, [0, 1]);
    expect($this->selection->rows($shown))->toBe([1]);
});

it('gives the caret as a place for editing, in a line or on a gap', function () {
    $comparison = EditedPairs::aligned(['a|a', '~|new', 'bcd|b'])->comparison;

    $this->selection->place(Side::LEFT, 2, 2);
    expect([$this->selection->position($comparison)->line, $this->selection->position($comparison)->offset])->toBe([1, 2]);

    $this->selection->place(Side::LEFT, 1);
    expect($this->selection->position($comparison)->isOnGap())->toBeTrue()
        ->and($this->selection->position($comparison)->row)->toBe(1);
});
