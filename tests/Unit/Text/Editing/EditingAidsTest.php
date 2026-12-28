<?php

use App\Text\Editing\EditingAids;

it('has every aid on, and tabs as tabs with a stop every eight columns', function () {
    expect(new EditingAids)->toEqual(new EditingAids(autoIndent: true, backspaceUnindents: true, tabInsertsSpaces: false, tabStop: 8));
});

it('refuses a tab stop outside 1 to 50', function (int $stop) {
    expect(fn () => new EditingAids(tabStop: $stop))->toThrow(InvalidArgumentException::class);
})->with([0, 51]);

it('counts columns, a tab going to the next stop', function (string $text, int $column) {
    expect(new EditingAids(tabStop: 4)->column($text))->toBe($column);
})->with([
    ['', 0],
    ['ab', 2],
    ["\t", 4],
    ["ab\t", 4],
    ["abcd\t", 8],
    ["\té\tx", 9],
]);

it('gives a tab, or spaces to the next stop', function () {
    $spaces = new EditingAids(tabInsertsSpaces: true, tabStop: 4);

    expect(new EditingAids()->tab('ab'))->toBe("\t")
        ->and($spaces->tab(''))->toBe('    ')
        ->and($spaces->tab('ab'))->toBe('  ')
        ->and($spaces->tab("\t"))->toBe('    ')
        ->and($spaces->tab('abc'))->toBe(' ');
});

it('takes one level off the front of a line', function (string $text, string $after) {
    expect(new EditingAids(tabStop: 4)->unindented($text))->toBe($after);
})->with([
    ["\tx", 'x'],
    ["\t\tx", "\tx"],
    ['    x', 'x'],
    ['      x', '  x'],
    ['  x', 'x'],
    ["  \tx", 'x'],
    ["   \t\tx", "\tx"],
    ['x  ', 'x  '],
    ['', ''],
]);

it('gives the leading whitespace of a line', function () {
    expect(EditingAids::leadingWhitespace(" \t x "))->toBe(" \t ")
        ->and(EditingAids::leadingWhitespace('  '))->toBe('  ')
        ->and(EditingAids::leadingWhitespace('x'))->toBe('');
});

it('cuts leading whitespace back to a column, never past it', function () {
    $aids = new EditingAids(tabStop: 4);

    expect($aids->cutTo('        ', 4))->toBe('    ')
        ->and($aids->cutTo("\t\t", 4))->toBe("\t")
        ->and($aids->cutTo("\t\t", 6))->toBe("\t")
        ->and($aids->cutTo("\t", 2))->toBe('');
});
