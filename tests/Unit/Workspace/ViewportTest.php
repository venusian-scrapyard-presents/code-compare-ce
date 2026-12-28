<?php

use App\Workspace\Viewport;

beforeEach(function () {
    $this->viewport = new Viewport;
    $this->viewport->hold(100, 10.5);
});

it('scrolls no further than the last row at the bottom, nor above the first', function () {
    $this->viewport->scrollTo(500);
    expect($this->viewport->top)->toBe(89.5)->and($this->viewport->last())->toBe(89.5);

    $this->viewport->scrollBy(-500);
    expect($this->viewport->top)->toBe(0.0);
});

it('comes back within the rows when there are fewer of them', function () {
    $this->viewport->scrollTo(80);
    $this->viewport->hold(20);
    expect($this->viewport->top)->toBe(9.5);

    $this->viewport->hold(5);
    expect($this->viewport->top)->toBe(0.0)->and($this->viewport->last())->toBe(0.0);
});

it('scrolls only as far as it takes to show a row', function (int $position, float $top) {
    $this->viewport->scrollTo(20);
    $this->viewport->reveal($position);

    expect($this->viewport->top)->toBe($top);
})->with([
    'in sight' => [25, 20.0],
    'above' => [12, 12.0],
    'below' => [40, 30.5],
    'cut off at the bottom' => [30, 20.5],
]);

it('scrolls only as far as it takes to show a stretch, or its beginning when it does not fit', function (float $from, float $to, float $top) {
    $this->viewport->scrollTo(20);
    $this->viewport->revealSpan($from, $to);

    expect($this->viewport->top)->toBe($top);
})->with([
    'in sight' => [21.5, 24.0, 20.0],
    'above' => [18.5, 22.0, 18.5],
    'below' => [28.0, 32.5, 22.0],
    'too long' => [25.0, 60.0, 25.0],
]);

it('takes a height that is no whole number of rows', function () {
    $this->viewport->hold(20.75, 10.0);
    $this->viewport->scrollTo(100);

    expect($this->viewport->top)->toBe(10.75);
});

it('moves by a page that keeps one row in sight', function () {
    expect($this->viewport->page())->toBe(9)
        ->and(new Viewport()->page())->toBe(1);
});
