<?php

use App\Text\Viewing\Ruler;
use App\Text\Viewing\StretchKind;

// A column is 10 wide, a tab stop every 4 columns, and a character that is not in ASCII 15 wide.
beforeEach(function () {
    $this->ruler = new Ruler(10.0, 4, fn (string $character) => $character === 'é' ? 10.0 : 15.0);
});

it('gives the place of a position', function (string $text, int $offset, float $x) {
    expect($this->ruler->x($text, $offset))->toBe($x);
})->with([
    'the start' => ['abc', 0, 0.0],
    'between letters' => ['abc', 2, 20.0],
    'the end' => ['abc', 3, 30.0],
    'after a tab at the start' => ["\tabc", 1, 40.0],
    'after a tab that has one column left' => ["abc\td", 4, 40.0],
    'after a tab that begins on a stop' => ["abcd\te", 5, 80.0],
    'after a wide character' => ['a世b', 4, 25.0],
    'after an accented letter of two characters' => ["e\u{301}b", 3, 15.0],
    'inside a character it stands at its start' => ['a世b', 2, 10.0],
    'after a control character, which is a box of two columns' => ["a\x01b", 2, 30.0],
    'a tab after a wide character goes to the next stop' => ["世\tb", 4, 40.0],
]);

it('gives the position nearest to a place', function (string $text, float $x, int $offset) {
    expect($this->ruler->offsetAt($text, $x))->toBe($offset);
})->with([
    'before the line' => ['abc', -5.0, 0],
    'the left half of a letter' => ['abc', 14.0, 1],
    'the right half of a letter' => ['abc', 16.0, 2],
    'past the end' => ['abc', 500.0, 3],
    'the left half of a tab' => ["\tabc", 15.0, 0],
    'the right half of a tab' => ["\tabc", 25.0, 1],
    'the left half of a wide character' => ['a世b', 16.0, 1],
    'the right half of a wide character' => ['a世b', 19.0, 4],
    'an empty line' => ['', 30.0, 0],
    'letters of two bytes' => ['éééa', 21.0, 4],
]);

it('comes back to every position it gave a place for', function (string $text) {
    preg_match_all('/\X/u', $text, $characters, PREG_OFFSET_CAPTURE);

    foreach ([...array_column($characters[0], 1), strlen($text)] as $offset) {
        expect($this->ruler->offsetAt($text, $this->ruler->x($text, $offset)))->toBe($offset);
    }
})->with(["\t\$a = 'é';\t// 世界", "one\x02two\u{85}", "👩‍👩‍👧 e\u{301}\t", 'plain']);

it('divides a line into stretches that are drawn alike', function () {
    $stretches = $this->ruler->stretches("ab\té世\x07");

    expect(array_map(fn ($stretch) => [$stretch->kind, $stretch->start, $stretch->end, $stretch->x, $stretch->width], $stretches))->toBe([
        [StretchKind::TEXT, 0, 2, 0.0, 20.0],
        [StretchKind::TAB, 2, 3, 20.0, 20.0],
        [StretchKind::TEXT, 3, 5, 40.0, 10.0],
        [StretchKind::TEXT, 5, 8, 50.0, 15.0],
        [StretchKind::CONTROL, 8, 9, 65.0, 20.0],
    ]);
});

it('stops at its limit in a very long line, and has one place for all that follows', function () {
    $ruler = new Ruler(10.0, 4, limit: 100);
    $text = str_repeat('x', 500);

    expect(array_last($ruler->stretches($text))->end)->toBe(100)
        ->and($ruler->x($text, 100))->toBe(1000.0)
        ->and($ruler->x($text, 500))->toBe(1010.0)
        ->and($ruler->offsetAt($text, 1000.0))->toBe(100)
        ->and($ruler->offsetAt($text, 9000.0))->toBe(500)
        ->and($ruler->isCut($text))->toBeTrue()
        ->and($ruler->isCut('x'))->toBeFalse();
});

it('counts columns when nothing is measured', function () {
    $columns = new Ruler;

    expect($columns->x("\ta", 2))->toBe(9.0)
        ->and($columns->x('世a', 4))->toBe(3.0);
});

it('finds how wide the widest of many lines is', function () {
    expect(new Ruler()->widest(['a', "\t\tab", 'abcdefghijklmno', '']))->toBe(18.0)
        ->and(new Ruler()->widest([]))->toBe(0.0)
        ->and(new Ruler(limit: 10)->widest([str_repeat('x', 50)]))->toBe(11.0);
});
