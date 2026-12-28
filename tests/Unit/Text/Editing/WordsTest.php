<?php

use App\Text\Editing\Words;

it('finds the word, the run of whitespace or the single symbol at a place', function (string $text, int $offset, string $piece) {
    [$start, $end] = Words::at($text, $offset);

    expect(substr($text, $start, $end - $start))->toBe($piece);
})->with([
    'inside a word' => ['$count_2 = 1;', 3, 'count_2'],
    'at the start of a word' => ['$count_2 = 1;', 1, 'count_2'],
    'just after a word' => ['a.count;', 7, 'count'],
    'whitespace between symbols' => ['+ 	 +', 2, " \t "],
    'one symbol of several' => ['a === b', 3, '='],
    'at the end of the line, what stands before it' => ['a b;', 4, ';'],
    'letters outside ASCII' => ['são João', 5, 'João'],
    'a letter and its combining accent' => ["cafe\u{301} x", 1, "cafe\u{301}"],
    'an emoji made of several characters' => ['a👩‍👩‍👧b', 1, 'a'],
    'nothing' => ['', 0, ''],
]);

it('finds the piece that the character at a place belongs to', function (string $text, int $offset, string $piece) {
    [$start, $end] = Words::under($text, $offset);

    expect(substr($text, $start, $end - $start))->toBe($piece);
})->with([
    'inside a word' => ['foo(bar)', 1, 'foo'],
    'the symbol just after a word' => ['foo(bar)', 3, '('],
    'whitespace just after a word' => ['foo  bar', 3, '  '],
    'at the end, the last piece' => ['foo(bar)', 8, ')'],
    'nothing' => ['', 0, ''],
]);

it('finds where a word starts and ends, passing whitespace on the way', function () {
    expect(Words::startBefore('foo bar  ', 9))->toBe(4)
        ->and(Words::startBefore('foo bar', 6))->toBe(4)
        ->and(Words::startBefore('foo();', 6))->toBe(5)
        ->and(Words::startBefore('   ', 3))->toBe(0)
        ->and(Words::startBefore('foo', 0))->toBe(0)
        ->and(Words::endAfter('foo  bar.', 3))->toBe(8)
        ->and(Words::endAfter('foo  bar.', 6))->toBe(8)
        ->and(Words::endAfter('foo  bar.', 8))->toBe(9)
        ->and(Words::endAfter('foo  ', 3))->toBe(5)
        ->and(Words::endAfter('foo', 3))->toBe(3);
});

it('steps over one character as it is seen', function (string $text, int $before, int $after) {
    expect(Words::characterBefore($text, strlen($text)))->toBe($before)
        ->and(Words::characterAfter($text, 0))->toBe($after);
})->with([
    'ASCII' => ['abc', 2, 1],
    'two bytes' => ['éaé', 3, 2],
    'a letter with a combining accent' => ["e\u{301}xe\u{301}", 4, 3],
    'a family of emoji' => ['👨‍👩‍👧x👨‍👩‍👧', 19, 18],
    'flags' => ['🇫🇷🇩🇪', 8, 8],
    'nothing' => ['', 0, 0],
]);
