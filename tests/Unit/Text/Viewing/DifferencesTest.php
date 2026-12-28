<?php

use App\Text\Difference;
use App\Text\LineResult;
use App\Text\Settings;
use App\Text\Side;
use App\Text\Viewing\Differences;
use App\Text\Viewing\VisibleRows;
use Tests\Fixtures\EditedPairs;

// Sections: rows 1 and 2, row 4 (only whitespace), row 6 (only on the right), rows 8 and 9.
beforeEach(function () {
    $this->comparison = EditedPairs::aligned([
        'a|a', 'one two|one 2', 'x|y', 'b|b', ' c|c', 'd|d', '~|new', 'e|e', 'f1gg2|f3gg4','only|~',
    ])->comparison;
    $this->all = VisibleRows::all(10);
    $this->differences = new Differences($this->comparison);
    $this->important = new Differences($this->comparison, ignoringUnimportant: true);
});

it('says what a row counts as', function () {
    expect($this->differences->result(1))->toBe(LineResult::IMPORTANT)
        ->and($this->differences->result(4))->toBe(LineResult::UNIMPORTANT)
        ->and($this->important->result(4))->toBe(LineResult::SAME)
        ->and($this->differences->isDifference(0))->toBeFalse();
});

it('goes from section to section', function (int $row, int $direction, ?int $from) {
    expect($this->differences->nextSection($row, $direction, $this->all)?->from)->toBe($from);
})->with([
    'from above' => [0, 1, 1],
    'out of the one it is in' => [1, 1, 4],
    'to one of one row' => [5, 1, 6],
    'to the last' => [6, 1, 8],
    'nothing below the last' => [8, 1, null],
    'back to the start of the one before' => [3, -1, 1],
    'back out of the one it is in' => [9, -1, 6],
    'nothing above the first' => [2, -1, null],
    'the first one from before the start' => [-1, 1, 1],
    'the last one from after the end' => [10, -1, 8],
]);

it('passes over unimportant sections when those are ignored', function () {
    expect($this->important->nextSection(1, 1, $this->all)->from)->toBe(6)
        ->and($this->important->nextSection(6, -1, $this->all)->from)->toBe(1);
});

it('finds each section when a filter hides what is between them', function () {
    $rows = VisibleRows::of($this->comparison, differences: true, same: false);

    expect($this->differences->nextSection(2, 1, $rows)->from)->toBe(4)
        ->and($this->differences->nextSection(4, 1, $rows)->from)->toBe(6)
        ->and($this->differences->nextSection(6, -1, $rows)->from)->toBe(4)
        ->and($this->differences->nextSection(0, 1, VisibleRows::of($this->comparison, differences: false, same: true)))->toBeNull();
});

it('goes from piece to piece, also within a line', function () {
    $next = fn (Side $side, int $row, int $offset, int $direction = 1) => $this->differences->nextPiece($side, $row, $offset, $direction, $this->all);

    expect($next(Side::LEFT, 0, 0))->toBe([1, 4])
        ->and($next(Side::LEFT, 1, 4))->toBe([2, 0])
        ->and($next(Side::LEFT, 5, 0))->toBe([6, 0])
        ->and($next(Side::LEFT, 7, 0))->toBe([8, 1])
        ->and($next(Side::LEFT, 8, 1))->toBe([8, 4])
        ->and($next(Side::LEFT, 9, 0))->toBeNull()
        ->and($next(Side::LEFT, 8, 4, -1))->toBe([8, 1])
        ->and($next(Side::LEFT, 8, 1, -1))->toBe([6, 0])
        ->and($next(Side::RIGHT, 0, 0, -1))->toBeNull();
});

it('marks what differs in each line of a row', function () {
    expect($this->differences->marks(1)->on(Side::LEFT))->toBe([[4, 7, Difference::IMPORTANT]])
        ->and($this->differences->marks(1)->on(Side::RIGHT))->toBe([[4, 5, Difference::IMPORTANT]])
        ->and($this->differences->marks(4)->on(Side::LEFT))->toBe([[0, 1, Difference::UNIMPORTANT]])
        ->and($this->differences->marks(6)->on(Side::RIGHT))->toBe([[0, 3, Difference::IMPORTANT]])
        ->and($this->differences->marks(0)->on(Side::LEFT))->toBe([])
        ->and($this->important->marks(4)->on(Side::LEFT))->toBe([]);
});

it('knows the marks of a row once they were worked out, and those of a row that is the same', function () {
    expect($this->differences->knownMarks(1))->toBeNull()
        ->and($this->differences->knownMarks(0)->on(Side::LEFT))->toBe([]);

    $marks = $this->differences->marks(1);
    expect($this->differences->knownMarks(1))->toBe($marks);
});

it('takes a line ending for a piece when endings are compared', function () {
    $comparison = EditedPairs::of("a\nb", "a\r\nb", new Settings(compareLineEndings: true))->comparison;

    expect(new Differences($comparison)->nextPiece(Side::LEFT, 0, 0, 1, VisibleRows::all(2)))->toBe([0, 1]);
});

it('looks into the beginning of a long stretch that differs, and marks the rest of it', function () {
    $left = 'same '.str_repeat('a1', 1000).' end';
    $right = 'same '.str_repeat('b2', 900).' end';
    $marks = new Differences(EditedPairs::aligned(["{$left}|{$right}"])->comparison)->marks(0);

    expect($marks->on(Side::LEFT))->toBe([[5, 2005, Difference::IMPORTANT]])
        ->and($marks->on(Side::RIGHT))->toBe([[5, 1805, Difference::IMPORTANT]])
        ->and($marks->pieces(Side::LEFT))->toBe([5]);
});

it('finds a difference that is past what is looked at of a very long line', function () {
    $start = str_repeat('é', 5000);
    $marks = new Differences(EditedPairs::aligned(["{$start}a|{$start}".str_repeat('b', 600)])->comparison)->marks(0);

    expect($marks->pieces(Side::LEFT))->toBe([10_000]);
});

it('counts the sections that matter, and those that do not', function () {
    expect($this->differences->count())->toBe([3, 1])
        ->and($this->important->count())->toBe([3, 0])
        ->and(new Differences(EditedPairs::aligned(['a|a'])->comparison)->count())->toBe([0, 0]);
});
