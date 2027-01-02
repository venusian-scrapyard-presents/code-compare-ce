<?php

use App\Folders\Alterations\NewNames;

it('finds what names have in common', function (array $names, string $mask) {
    expect(NewNames::common($names))->toBe($mask);
})->with([
    'one name' => [['abc.txt'], 'abc.txt'],
    'one character' => [['abc1.txt', 'abc2.txt'], 'abc?.txt'],
    'of different lengths' => [['report9.txt', 'report10.txt'], 'report*.txt'],
    'one inside the other' => [['a.txt', 'a.b.txt'], 'a.*txt'],
    'nothing' => [['ab', 'cde'], '*'],
    'letters of several bytes' => [['é1ü', 'é2ü'], 'é?ü'],
]);

it('has the wildcards of a mask stand for what differs', function (array $names, string $mask, array $new) {
    expect(NewNames::byMask($names, $mask))->toBe($new);
})->with([
    'another end' => [['abc1.txt', 'abc2.txt'], 'abc?.bak', ['abc1.bak', 'abc2.bak']],
    'a longer beginning' => [['shot1.png', 'shot2.png'], 'holiday-?.png', ['holiday-1.png', 'holiday-2.png']],
    'of different lengths' => [['report9.txt', 'report10.txt'], '* report.md', ['9 report.md', '10 report.md']],
    'character by character' => [['a12', 'a34'], '?-?', ['1-2', '3-4']],
    'the rest after one' => [['a123', 'a456'], '?/*', ['1/23', '4/56']],
    'more than there is' => [['a1', 'a2'], 'b???', ['b1', 'b2']],
    'no wildcard' => [['a1', 'a2'], 'same', ['same', 'same']],
]);

it('gives every name back by the mask that they have in common', function (array $names) {
    expect(NewNames::byMask($names, NewNames::common($names)))->toBe($names);
})->with([[['abc1.txt', 'abc2.txt']], [['report9.txt', 'report10.txt']], [['x', 'y', 'zz']], [['a.txt', 'a.b.txt']], [['only.txt']], [['é1ü', 'é2ü']]]);

it('makes a name by a regular expression', function () {
    expect(NewNames::byPattern('abc1.txt', 'txt', 'bak'))->toBe('abc1.bak')
        ->and(NewNames::byPattern('abc1.txt', '.*(\d\.txt)', 'xyz$1'))->toBe('xyz1.txt')
        ->and(NewNames::byPattern('a~b', '~', '-'))->toBe('a-b')
        ->and(fn () => NewNames::byPattern('a', '(', ''))->toThrow(InvalidArgumentException::class);
});

it('knows what is no name', function (string $name, bool $isOne) {
    expect(is_null(NewNames::problemWith($name)))->toBe($isOne);
})->with([['a.txt', true], ['.hidden', true], ['', false], [' ', false], ['..', false], ['a/b', false], [str_repeat('x', 256), false]]);
