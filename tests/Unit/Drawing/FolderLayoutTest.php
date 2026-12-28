<?php

use App\Drawing\FolderLayout;
use App\Drawing\Part;
use App\Folders\Side;
use App\Folders\SortColumn;
use App\Sessions\Columns;
use Surface\Contracts\Drawing\Commands\Rect;

// Two panes of 500 points with a gutter of 26: rows of 20 points under headers of 22.
beforeEach(function () {
    $this->layout = new FolderLayout(1026.0, 222.0, top: 10.0);
});

it('has two panes of the same width with the gutter between them', function () {
    expect($this->layout->pane(Side::LEFT))->toEqual(new Rect(0.0, 22.0, 500.0, 200.0))
        ->and($this->layout->pane(Side::RIGHT))->toEqual(new Rect(526.0, 22.0, 500.0, 200.0))
        ->and($this->layout->seen())->toBe(10.0);
});

it('gives the name what the other columns leave, the same in both panes', function () {
    expect($this->layout->cells(Side::LEFT))->toBe([
        [SortColumn::NAME, 0.0, 220.0],
        [SortColumn::SIZE, 220.0, 90.0],
        [SortColumn::MODIFIED, 310.0, 190.0],
    ])->and($this->layout->cells(Side::RIGHT)[1])->toBe([SortColumn::SIZE, 746.0, 90.0]);
});

it('uses the widths of the session and leaves out a column that is not shown', function () {
    $layout = new FolderLayout(1026.0, 222.0, new Columns(size: false, modifiedWidth: 200));

    expect($layout->cells(Side::LEFT))->toBe([
        [SortColumn::NAME, 0.0, 300.0],
        [SortColumn::MODIFIED, 300.0, 200.0],
    ]);
});

it('keeps room for the name in a pane too narrow for every column', function (float $width, array $widths) {
    // The panes of a canvas this wide have the width given.
    $cells = new FolderLayout(2 * $width + 26.0, 100.0)->cells(Side::LEFT);

    expect(array_column($cells, 2))->toBe($widths);
})->with([
    [300.0, [120.0, 90.0, 90.0]],
    [190.0, [120.0, 70.0, 0.0]],
    [100.0, [100.0, 0.0, 0.0]],
]);

it('has columns of no width on a canvas with no room for a pane', function () {
    expect(array_column(new FolderLayout(10.0, 5.0)->cells(Side::RIGHT), 2))->toBe([0.0, 0.0, 0.0]);
});

it('tells which row and side a point is in', function (float $x, float $y, ?Side $side, int $position) {
    $place = $this->layout->at($x, $y);

    expect($place->part)->toBe(Part::ROWS)
        ->and($place->side)->toBe($side)
        ->and($place->position)->toBe($position);
})->with([
    'the first row' => [10.0, 22.0, Side::LEFT, 10],
    'its last point' => [499.9, 41.9, Side::LEFT, 10],
    'the next row, in the gutter' => [500.0, 42.0, null, 11],
    'the right pane' => [526.0, 100.0, Side::RIGHT, 13],
    'below the canvas, in a drag' => [600.0, 262.0, Side::RIGHT, 22],
]);

it('counts a drag above the headers as rows further up', function () {
    expect($this->layout->at(10.0, 1.0)->position)->toBe(8)
        ->and($this->layout->at(10.0, -40.0)->position)->toBe(6);
});

it('counts rows from where a half-scrolled list stands', function () {
    $layout = new FolderLayout(1026.0, 222.0, top: 10.5);

    expect($layout->at(0.0, 22.0)->position)->toBe(10)
        ->and($layout->at(0.0, 32.0)->position)->toBe(11)
        ->and($layout->row(10)->y)->toBe(12.0)
        ->and($layout->row(11)->y)->toBe(32.0)
        ->and($layout->shown())->toBe([10, 20]);
});

it('shows exactly the rows that fit', function () {
    expect($this->layout->shown())->toBe([10, 19]);
});

it('tells which header or edge a point is in', function (float $x, Part $part, ?Side $side, ?SortColumn $column) {
    $place = $this->layout->at($x, 10.0);

    expect([$place->part, $place->side, $place->column])->toBe([$part, $side, $column]);
})->with([
    'the name' => [100.0, Part::HEADER, Side::LEFT, SortColumn::NAME],
    'the edge of the size, from the left' => [217.5, Part::EDGE, Side::LEFT, SortColumn::SIZE],
    'and from the right' => [222.5, Part::EDGE, Side::LEFT, SortColumn::SIZE],
    'the size' => [270.0, Part::HEADER, Side::LEFT, SortColumn::SIZE],
    'the gutter' => [510.0, Part::BLANK_HEADER, null, null],
    'the time on the right' => [1000.0, Part::HEADER, Side::RIGHT, SortColumn::MODIFIED],
]);

it('has the edges to drag where it finds them', function () {
    foreach ($this->layout->edges() as $edge) {
        expect($this->layout->at($edge->x + $edge->width / 2, 5.0)->part)->toBe(Part::EDGE);
    }

    expect($this->layout->edges())->toHaveCount(4);
});

it('has no edges that lie over each other in a narrow pane', function (float $width) {
    $edges = new FolderLayout($width, 100.0)->edges();

    foreach ($edges as $index => $edge) {
        expect($edge->x)->toBeGreaterThanOrEqual(isset($edges[$index - 1]) ? $edges[$index - 1]->x + 6.0 : 0.0);
    }

    expect(count($edges))->toBeLessThan(5);
})->with([0.0, 100.0, 346.0, 360.0, 526.0, 1026.0]);

it('widens a column by dragging its edge to the left', function () {
    expect($this->layout->dragged(SortColumn::SIZE, -30.0))->toEqual(new Columns(sizeWidth: 120))
        ->and($this->layout->dragged(SortColumn::MODIFIED, 10.4))->toEqual(new Columns(modifiedWidth: 180));
});

it('leaves a dragged column a width to grasp, and the name some room', function () {
    expect($this->layout->dragged(SortColumn::SIZE, 500.0)->sizeWidth)->toBe(40)
        ->and($this->layout->dragged(SortColumn::SIZE, -500.0)->sizeWidth)->toBe(190);
});

it('indents by level and finds the expand control there', function () {
    $top = $this->layout->nameParts(Side::LEFT, 0);
    $deep = $this->layout->nameParts(Side::RIGHT, 2);

    expect($deep['text'] - $top['text'])->toBe(526.0 + 32.0)
        ->and($this->layout->isOnExpander($top['expander'] + 5.0, Side::LEFT, 0))->toBeTrue()
        ->and($this->layout->isOnExpander($top['mark'], Side::LEFT, 0))->toBeFalse()
        ->and($this->layout->isOnExpander($top['expander'] + 5.0, Side::LEFT, 2))->toBeFalse()
        ->and($this->layout->isOnExpander($deep['expander'] + 5.0, Side::RIGHT, 2))->toBeTrue();
});

it('finds no expand control beyond the name column', function () {
    $x = $this->layout->nameParts(Side::LEFT, 16)['expander'] + 1.0;

    expect($x)->toBeGreaterThan(250.0)
        ->and($this->layout->isOnExpander($x, Side::LEFT, 16))->toBeFalse();
});

it('gives a drop in the gutter to the nearer side', function () {
    expect($this->layout->nearerSide(512.0))->toBe(Side::LEFT)
        ->and($this->layout->nearerSide(514.0))->toBe(Side::RIGHT);
});
