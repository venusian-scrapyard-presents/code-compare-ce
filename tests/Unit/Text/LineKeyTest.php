<?php

use App\Text\Importance;
use App\Text\LineKey;
use App\Text\LineWeight;

it('keys a line by its important characters, and an unimportant one by its raw text', function (string $text, Importance $importance, string $key, bool $important) {
    $line = LineKey::of($text, $importance);

    expect($line->text)->toBe($key)
        ->and($line->isImportant)->toBe($important);
})->with([
    'important' => ["\t\$a = 1;  ", new Importance, '$a=1;', true],
    'letter case kept' => ['$Foo', new Importance, '$Foo', true],
    'letter case folded' => ['$Foo', new Importance(caseSensitive: false), '$foo', true],
    'whitespace only' => [" \t", new Importance, " \t", false],
    'empty' => ['', new Importance, '', false],
    'unimportant text, whose case is kept' => ['Foo ', new Importance(everythingElse: false, caseSensitive: false), 'Foo ', false],
]);

it('matches lines whose keys are equal', function (string $one, string $other, bool $match) {
    expect(LineKey::of($one, new Importance)->matches(LineKey::of($other, new Importance)))->toBe($match)
        ->and(LineKey::of($other, new Importance)->matches(LineKey::of($one, new Importance)))->toBe($match);
})->with([
    'the same text' => ['$a = 1;', '$a = 1;', true],
    'another indentation' => ["\t\$a = 1;", '  $a=1;', true],
    'another letter case' => ['$Foo', '$foo', false],
    'the same whitespace' => ['  ', '  ', true],
    'different whitespace' => ['  ', "\t", false],
    'empty lines' => ['', '', true],
    'numbers that are equal as numbers' => ['1e3', '1000', false],
]);

it('tells lines apart whose hashes collide', function () {
    expect(crc32('plumless'))->toBe(crc32('buckeroo'))
        ->and(LineKey::of('plumless', new Importance)->matches(LineKey::of('buckeroo', new Importance)))->toBeFalse();
});

it('weighs a line by the table', function (string $text, int $weight) {
    expect(LineKey::of($text, new Importance)->weight)->toBe($weight);
})->with([
    'empty' => ['', 2],
    'unimportant, not empty' => ["\t", 31],
    'important' => ['}', 70],
]);

it('weighs a line with a priority by the formula', function (int $priority, int $important, int $unimportant) {
    expect(LineWeight::of('a', true, $priority))->toBe($important)
        ->and(LineWeight::of(' ', false, $priority))->toBe($unimportant)
        ->and(LineWeight::of('', false, $priority))->toBe(2);
})->with([
    [5, 60, 35],
    [100, 250, 130],
    [500, 1_050, 530],
    [1_000, 2_050, 1_030],
    [5_000, 10_050, 5_030],
]);
