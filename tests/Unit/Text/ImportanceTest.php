<?php

use App\Text\CharacterClass;
use App\Text\Document;
use App\Text\Importance;
use App\Text\Span;

/**
 * The spans of a line as rows of class, start and end.
 *
 * @return list<array{CharacterClass, int, int}>
 */
function classesOf(string $text): array
{
    return array_map(
        fn (Span $span) => [$span->class, $span->start, $span->end],
        new Importance()->spans($text),
    );
}

it('divides a line into the four classes', function (string $text, array $classes) {
    expect(classesOf($text))->toBe($classes);
})->with([
    'nothing' => ['', []],
    'no whitespace' => ['foo', [[CharacterClass::OTHER, 0, 3]]],
    'all four' => ["\t foo  bar \t", [
        [CharacterClass::LEADING_WHITESPACE, 0, 2],
        [CharacterClass::OTHER, 2, 5],
        [CharacterClass::EMBEDDED_WHITESPACE, 5, 7],
        [CharacterClass::OTHER, 7, 10],
        [CharacterClass::TRAILING_WHITESPACE, 10, 12],
    ]],
    'only whitespace, which is leading' => [" \t ", [[CharacterClass::LEADING_WHITESPACE, 0, 3]]],
    'whitespace is space and tab only' => ["a\u{A0}\x0Bb", [[CharacterClass::OTHER, 0, 5]]],
    'positions are bytes' => ['é 😀 x', [
        [CharacterClass::OTHER, 0, 2],
        [CharacterClass::EMBEDDED_WHITESPACE, 2, 3],
        [CharacterClass::OTHER, 3, 7],
        [CharacterClass::EMBEDDED_WHITESPACE, 7, 8],
        [CharacterClass::OTHER, 8, 9],
    ]],
    'an accent that follows a space stands by itself' => ["a \u{301}b", [
        [CharacterClass::OTHER, 0, 1],
        [CharacterClass::EMBEDDED_WHITESPACE, 1, 2],
        [CharacterClass::OTHER, 2, 5],
    ]],
]);

it('finds only everything else important by default, letter case included', function () {
    $flags = array_map(
        fn (Span $span) => [$span->class, $span->important, $span->caseSensitive],
        new Importance()->spans(' a b '),
    );

    expect($flags)->toBe([
        [CharacterClass::LEADING_WHITESPACE, false, false],
        [CharacterClass::OTHER, true, true],
        [CharacterClass::EMBEDDED_WHITESPACE, false, false],
        [CharacterClass::OTHER, true, true],
        [CharacterClass::TRAILING_WHITESPACE, false, false],
    ]);
});

it('takes the case switch off everything else', function () {
    expect(new Importance(caseSensitive: false)->spans('a')[0]->caseSensitive)->toBeFalse();
});

it('joins the important characters', function (Importance $importance, string $text, string $important) {
    expect($importance->importantText($text))->toBe($important);
})->with([
    'by default' => [new Importance, "\tint  x = 'É';  ", "intx='É';"],
    'with leading whitespace' => [new Importance(leadingWhitespace: true), "\t int  x  ", "\t intx"],
    'with embedded whitespace' => [new Importance(embeddedWhitespace: true), "\t int  x  ", 'int  x'],
    'with trailing whitespace' => [new Importance(trailingWhitespace: true), "\t int  x \t", "intx \t"],
    'with everything' => [new Importance(true, true, true), "\t int  x \t", "\t int  x \t"],
    'with whitespace alone' => [new Importance(true, true, true, false), "\tint  x ", "\t   "],
    'with nothing' => [new Importance(everythingElse: false), "\tint  x ", ''],
    'only whitespace' => [new Importance, " \t ", ''],
    'only whitespace, being leading' => [new Importance(leadingWhitespace: true), " \t ", " \t "],
    'only whitespace, not being trailing' => [new Importance(trailingWhitespace: true), " \t ", ''],
]);

it('joins exactly the spans that are important', function (Importance $importance) {
    foreach (['', ' ', "\t a  b\tc  ", 'é 😀 ', '  x', 'x  '] as $text) {
        $joined = '';

        foreach ($importance->spans($text) as $span) {
            $joined .= $span->important ? substr($text, $span->start, $span->end - $span->start) : '';
        }

        expect($importance->importantText($text))->toBe($joined);
    }
})->with(function () {
    foreach (range(0, 15) as $switches) {
        yield [new Importance((bool) ($switches & 1), (bool) ($switches & 2), (bool) ($switches & 4), (bool) ($switches & 8))];
    }
});

it('folds letter case one character to one when case is off', function (string $one, string $other, bool $equal) {
    $importance = new Importance(caseSensitive: false);

    expect($importance->importantText($one) === $importance->importantText($other))->toBe($equal);
})->with([
    ['Foo', 'fOO', true],
    ['ÉCOLE', 'école', true],
    ['ΣΑΣ', 'σας', true],
    ['Ж', 'ж', true],
    ['𐐀', '𐐨', true],
    ['straße', 'STRASSE', false],
    ["\u{E9}", "e\u{301}", false],
]);

it('gives a changed copy', function () {
    $importance = new Importance;

    expect($importance->with(caseSensitive: false))->toEqual(new Importance(caseSensitive: false))
        ->and($importance->caseSensitive)->toBeTrue();
});

it('classifies every line of a large file', function () {
    $document = Document::fromBytes(str_repeat("    \$value = compute(\$input, 'text');  \n", 20_000));
    $spans = 0;

    foreach ($document->lines() as $line) {
        $spans += count(new Importance()->spans($line->text));
    }

    // Four stretches of text, the three gaps between them, and the whitespace at both ends.
    expect($spans)->toBe(20_000 * 9);
});
