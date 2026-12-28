<?php

use App\Views\ListRows;

beforeEach(function () {
    $this->rows = new ListRows(height: 28, spacing: 2);
});

it('leaves a list alone that shows the whole row', function (int $row, int $top) {
    expect($this->rows->reveal($row, $top, 100))->toBeNull();
})->with([
    'the first at the top' => [0, 0],
    'one in the middle' => [1, 0],
    'one that ends where the list does' => [3, 18],
    'one that begins where the list does' => [4, 120],
]);

it('scrolls up to the top of a row that is above, or cut there', function () {
    expect($this->rows->reveal(0, 300, 100))->toBe(0)
        ->and($this->rows->reveal(4, 121, 100))->toBe(120);
});

it('scrolls down until the end of a row that is below, or cut there', function () {
    expect($this->rows->reveal(9, 0, 100))->toBe(198)
        ->and($this->rows->reveal(3, 17, 100))->toBe(18);
});

it('shows the top of a row that is higher than the list', function () {
    expect($this->rows->reveal(2, 0, 10))->toBe(60);
});

it('waits for a list that has no height yet', function () {
    expect($this->rows->reveal(9, 0, 0))->toBeNull();
});
