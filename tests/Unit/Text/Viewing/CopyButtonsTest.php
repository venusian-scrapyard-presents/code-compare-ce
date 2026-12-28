<?php

use App\Text\Side;
use App\Text\Viewing\CopyButtons;
use App\Text\Viewing\CopyMark;
use App\Text\Viewing\Differences;
use App\Text\Viewing\Selection;
use App\Text\Viewing\VisibleRows;
use Tests\Fixtures\EditedPairs;

// Rows 1 and 2 are a section, row 4 is on the left only, rows 6 and 7 are a line that changed and one on the right.
beforeEach(function () {
    $this->comparison = EditedPairs::aligned(['a|a', 'b1|b2', 'c1|c2', 'd|d', 'only|~', 'e|e', 'f1|f2', '~|new', 'g|g'])->comparison;
    $this->differences = new Differences($this->comparison);
    $this->rows = VisibleRows::all(count($this->comparison));
    $this->selection = new Selection;
    $this->buttons = fn (bool ...$editable) => new CopyButtons($this->comparison, $this->differences, $this->rows, $this->selection, ...$editable);
    $this->on = function (Side $side, bool ...$editable): array {
        $buttons = ($this->buttons)(...$editable);

        return array_filter(array_map(fn (int $row) => $buttons->at($side, $row), range(0, 8)), fn (?CopyMark $mark) => ! is_null($mark));
    };
});

it('has a button on the first row of each section, which says when it takes lines out', function () {
    expect(($this->on)(Side::LEFT))->toBe([1 => CopyMark::COPY, 4 => CopyMark::COPY, 6 => CopyMark::COPY_AND_REMOVE])
        ->and(($this->on)(Side::RIGHT))->toBe([1 => CopyMark::COPY, 4 => CopyMark::REMOVE, 6 => CopyMark::COPY])
        ->and(($this->buttons)()->rows(Side::LEFT, 1))->toBe([1, 2])
        ->and(($this->buttons)()->rows(Side::LEFT, 2))->toBe([]);
});

it('has none towards a side that cannot be edited', function () {
    expect(($this->on)(Side::LEFT, rightIsEditable: false))->toBe([])
        ->and(($this->on)(Side::RIGHT, rightIsEditable: false))->not->toBe([])
        ->and(($this->on)(Side::RIGHT, leftIsEditable: false))->toBe([]);
});

it('moves to the first selected row and acts on the selection, on its side only', function () {
    $this->selection->selectRows(Side::LEFT, [0, 1]);

    expect(array_keys(($this->on)(Side::LEFT)))->toBe([0, 4, 6])
        ->and(($this->buttons)()->rows(Side::LEFT, 0))->toBe([0, 1])
        ->and(array_keys(($this->on)(Side::RIGHT)))->toBe([1, 4, 6]);

    // Two groups, of which neither reaches into the section between them.
    $this->selection->selectRows(Side::LEFT, [1]);
    $this->selection->toggleRow(Side::LEFT, 6);
    expect(array_keys(($this->on)(Side::LEFT)))->toBe([1, 4])
        ->and(($this->buttons)()->rows(Side::LEFT, 1))->toBe([1, 6]);
});

it('stays with the section while only part of a line is selected', function () {
    $this->selection->select(Side::LEFT, 2, 0, 2, 1);
    expect(array_keys(($this->on)(Side::LEFT)))->toBe([1, 4, 6])
        ->and(($this->buttons)()->isOfSelection(Side::LEFT, 1))->toBeFalse();

    $this->selection->select(Side::LEFT, 2, 0, 3, 1);
    expect(array_keys(($this->on)(Side::LEFT)))->toBe([2, 4, 6]);
});

it('has a button for one selected row wherever it is, also where nothing differs', function () {
    // A row that is the same on both sides, in no section.
    $this->selection->selectRows(Side::LEFT, [3]);
    expect(array_keys(($this->on)(Side::LEFT)))->toBe([1, 3, 4, 6])
        ->and(($this->buttons)()->rows(Side::LEFT, 3))->toBe([3])
        ->and(($this->buttons)()->isOfSelection(Side::LEFT, 3))->toBeTrue()
        ->and(($this->buttons)()->isOfSelection(Side::LEFT, 1))->toBeFalse()
        ->and(($this->buttons)()->isOfSelection(Side::RIGHT, 3))->toBeFalse()
        ->and(array_keys(($this->on)(Side::RIGHT)))->toBe([1, 4, 6]);

    // The second row of a section: its button stands there, and the section's own gives way.
    $this->selection->selectRows(Side::LEFT, [2]);
    expect(array_keys(($this->on)(Side::LEFT)))->toBe([2, 4, 6])
        ->and(($this->buttons)()->rows(Side::LEFT, 2))->toBe([2])
        ->and(($this->buttons)()->isOfSelection(Side::LEFT, 2))->toBeTrue();
});

it('has no button for a selected row towards a side that cannot be edited', function () {
    $this->selection->selectRows(Side::LEFT, [3]);

    expect(array_keys(($this->on)(Side::LEFT, rightIsEditable: false)))->toBe([])
        ->and(($this->buttons)(rightIsEditable: false)->isOfSelection(Side::LEFT, 3))->toBeFalse();
});

it('goes by the rows that are shown', function () {
    $this->rows = VisibleRows::of($this->comparison, differences: false, same: true);
    expect(($this->on)(Side::LEFT))->toBe([]);
});
