<?php

use App\Text\BinaryCheck;
use App\Text\Encoding;

it('calls a file binary when more than 2 percent of it are control bytes', function (string $bytes, bool $binary) {
    expect(BinaryCheck::isBinary($bytes, Encoding::UTF_8))->toBe($binary);
})->with([
    'nothing' => ['', false],
    'text' => ["plain\ttext\r\nwith a form feed\f\n", false],
    '2 in 100' => [str_repeat('a', 98)."\x01\x02", false],
    '3 in 100' => [str_repeat('a', 97)."\x01\x02\x1F", true],
    'tab, line feed, form feed and carriage return' => ["\t\n\f\r", false],
    'the vertical tab, which is not among them' => ["\x0B", true],
    'the delete character, which is above the range' => ["\x7F\x7F", false],
]);

it('counts a zero byte only when the byte before it is zero too', function (string $bytes, bool $binary) {
    expect(BinaryCheck::isBinary($bytes, Encoding::UTF_8))->toBe($binary);
})->with([
    'zeros standing alone' => [str_repeat("\0a", 50), false],
    'a pair counts once' => [str_repeat('a', 48)."\0\0", false],
    'a pair counts once, above the limit' => [str_repeat('a', 47)."\0\0", true],
    'three in a row count twice' => [str_repeat('a', 97)."\0\0\0", false],
    'four in a row count three times' => [str_repeat('a', 96)."\0\0\0\0", true],
]);

it('leaves the last 1A out of the count', function (string $bytes, bool $binary) {
    expect(BinaryCheck::isBinary($bytes, Encoding::UTF_8))->toBe($binary);
})->with([
    'one' => ["a\x1A", false],
    'two' => ["a\x1A\x1A", true],
]);

it('looks at the first 61,440 bytes only', function () {
    expect(BinaryCheck::isBinary(str_repeat('a', 61_440).str_repeat("\x01", 61_440), Encoding::UTF_8))->toBeFalse()
        ->and(BinaryCheck::isBinary(str_repeat('a', 61_439).str_repeat("\x01", 61_440), Encoding::UTF_8))->toBeFalse()
        ->and(BinaryCheck::isBinary(str_repeat("\x01", 61_440).str_repeat('a', 900_000), Encoding::UTF_8))->toBeTrue();
});

it('never calls UTF-16 text binary', function () {
    expect(BinaryCheck::isBinary("\0\0\0\0\x01\0", Encoding::UTF_16LE))->toBeFalse()
        ->and(BinaryCheck::isBinary("\0\0\0\0\0\x01", Encoding::UTF_16BE))->toBeFalse()
        ->and(BinaryCheck::isBinary("\0\0\0\0\x01\0", Encoding::WINDOWS_1252))->toBeTrue();
});
