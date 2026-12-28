<?php

use App\Text\CharacterClass;
use App\Text\Difference;
use App\Text\Importance;
use App\Text\Inline;
use App\Text\Line;
use App\Text\LineEnding;
use App\Text\Segment;
use App\Text\Settings;

/**
 * The segments of a row's text as an outcome, the left text and the right text each.
 *
 * @return list<array{string, string, string}>
 */
function segmentTexts(?string $left, ?string $right, Settings $settings = new Settings): array
{
    $segments = new Inline($settings)->segments(
        is_null($left) ? null : new Line($left),
        is_null($right) ? null : new Line($right),
    );

    return array_map(fn (Segment $segment) => [
        strtolower($segment->difference->name),
        substr($left ?? '', $segment->leftStart, $segment->leftEnd - $segment->leftStart),
        substr($right ?? '', $segment->rightStart, $segment->rightEnd - $segment->rightStart),
    ], array_slice($segments, 0, -1));
}

it('marks every character of an orphan line by itself, important or not', function () {
    expect(segmentTexts('  foo bar ', null))->toBe([
        ['unimportant', '  ', ''],
        ['important', 'foo', ''],
        ['unimportant', ' ', ''],
        ['important', 'bar', ''],
        ['unimportant', ' ', ''],
    ])->and(segmentTexts(null, "\tx"))->toBe([
        ['unimportant', '', "\t"],
        ['important', '', 'x'],
    ])->and(segmentTexts('', null))->toBe([]);
});

it('marks everything in a row of two equal lines as the same', function () {
    expect(segmentTexts(' a b', ' a b'))->toBe([
        ['same', ' ', ' '],
        ['same', 'a', 'a'],
        ['same', ' ', ' '],
        ['same', 'b', 'b'],
    ])->and(segmentTexts('', ''))->toBe([]);
});

it('pairs the important characters from the left up to the first that differ, then matches the rest', function () {
    expect(segmentTexts('$total = 10;', '$total = 25;'))->toBe([
        ['same', '$total', '$total'],
        ['same', ' ', ' '],
        ['same', '=', '='],
        ['same', ' ', ' '],
        ['important', '10', ''],
        ['important', '', '25'],
        ['same', ';', ';'],
    ]);
});

it('finds what two changed lines keep behind the change', function () {
    expect(segmentTexts('return $this->name;', 'return $this->title;'))->toBe([
        ['same', 'return', 'return'],
        ['same', ' ', ' '],
        ['same', '$this->', '$this->'],
        ['important', 'nam', ''],
        ['important', '', 'titl'],
        ['same', 'e;', 'e;'],
    ])->and(segmentTexts('if ($a) {', 'if ($a && $b) {'))->toBe([
        ['same', 'if', 'if'],
        ['same', ' ', ' '],
        ['same', '($a', '($a'],
        ['unimportant', '', ' '],
        ['important', '', '&&'],
        ['unimportant', '', ' '],
        ['important', '', '$b'],
        ['same', ')', ')'],
        ['same', ' ', ' '],
        ['same', '{', '{'],
    ]);
});

it('pairs equal characters in order', function () {
    expect(segmentTexts('foo(a, b)', 'foo(b, a)'))->toBe([
        ['same', 'foo(', 'foo('],
        ['important', 'a', ''],
        ['important', '', 'b'],
        ['same', ',', ','],
        ['same', ' ', ' '],
        ['important', 'b', ''],
        ['important', '', 'a'],
        ['same', ')', ')'],
    ]);
});

it('marks unimportant characters with nothing opposite as an unimportant difference', function () {
    expect(segmentTexts('  x', '    x'))->toBe([
        ['same', '  ', '  '],
        ['unimportant', '', '  '],
        ['same', 'x', 'x'],
    ])->and(segmentTexts("\tx", '    x'))->toBe([
        ['unimportant', "\t", ''],
        ['unimportant', '', '    '],
        ['same', 'x', 'x'],
    ])->and(segmentTexts('a  =  b', 'a = b'))->toBe([
        ['same', 'a', 'a'],
        ['same', ' ', ' '],
        ['unimportant', ' ', ''],
        ['same', '=', '='],
        ['same', ' ', ' '],
        ['unimportant', ' ', ''],
        ['same', 'b', 'b'],
    ])->and(segmentTexts('x = 1;', 'x = 1; // note'))->toBe([
        ['same', 'x', 'x'],
        ['same', ' ', ' '],
        ['same', '=', '='],
        ['same', ' ', ' '],
        ['same', '1;', '1;'],
        ['unimportant', '', ' '],
        ['important', '', '//'],
        ['unimportant', '', ' '],
        ['important', '', 'note'],
    ]);
});

it('marks characters that match only by letter case as an unimportant difference', function () {
    $ignoringCase = new Settings(new Importance(caseSensitive: false));

    expect(segmentTexts('$Foo', '$foo', $ignoringCase))->toBe([
        ['same', '$', '$'],
        ['unimportant', 'F', 'f'],
        ['same', 'oo', 'oo'],
    ])->and(segmentTexts('$Foo', '$foo'))->toBe([
        ['same', '$', '$'],
        ['important', 'F', ''],
        ['important', '', 'f'],
        ['same', 'oo', 'oo'],
    ])->and(segmentTexts('Straße', 'STRASSE', $ignoringCase))->toBe([
        ['same', 'S', 'S'],
        ['unimportant', 'tra', 'TRA'],
        ['important', 'ß', ''],
        ['important', '', 'SS'],
        ['unimportant', 'e', 'E'],
    ]);
});

it('gives a character between two differences of its token that difference, and its partner too', function () {
    expect(segmentTexts('abcdefg', 'abXdYfg'))->toBe([
        ['same', 'ab', 'ab'],
        ['important', 'c', ''],
        ['important', '', 'X'],
        ['important', 'd', 'd'],
        ['important', 'e', ''],
        ['important', '', 'Y'],
        ['same', 'fg', 'fg'],
    ]);
});

it('does not smooth across tokens', function () {
    expect(segmentTexts('a b c', 'x b y'))->toBe([
        ['important', 'a', ''],
        ['important', '', 'x'],
        ['same', ' ', ' '],
        ['same', 'b', 'b'],
        ['same', ' ', ' '],
        ['important', 'c', ''],
        ['important', '', 'y'],
    ]);
});

it('gives a segment with nothing opposite an empty partner at the place it would go in', function () {
    $segments = new Inline()->segments(new Line('ab'), new Line('aXb'));

    expect($segments[1])->toEqual(new Segment(Difference::IMPORTANT, 1, 1, 1, 2, rightClass: CharacterClass::OTHER))
        ->and($segments[2])->toEqual(new Segment(Difference::SAME, 1, 2, 2, 3, CharacterClass::OTHER, CharacterClass::OTHER));
});

it('counts positions in bytes and never cuts a character', function () {
    $segments = new Inline()->segments(new Line('é😀1'), new Line('é😀2'));

    expect($segments[0])->toEqual(new Segment(Difference::SAME, 0, 6, 0, 6, CharacterClass::OTHER, CharacterClass::OTHER))
        ->and($segments[1])->toEqual(new Segment(Difference::IMPORTANT, 6, 7, 6, 6, leftClass: CharacterClass::OTHER))
        ->and($segments[2])->toEqual(new Segment(Difference::IMPORTANT, 7, 7, 6, 7, rightClass: CharacterClass::OTHER));
});

it('starts a new segment where the class of the characters changes', function () {
    $segments = new Inline()->segments(new Line(' a'), null);

    expect($segments[0])->toEqual(new Segment(Difference::UNIMPORTANT, 0, 1, 0, 0, leftClass: CharacterClass::LEADING_WHITESPACE))
        ->and($segments[1])->toEqual(new Segment(Difference::IMPORTANT, 1, 2, 0, 0, leftClass: CharacterClass::OTHER));
});

it('ends with a segment for the line endings, a difference only when endings are compared and differ', function () {
    $windows = new Line('a', LineEnding::WINDOWS);
    $unix = new Line('abc', LineEnding::UNIX);
    $comparing = new Inline(new Settings(compareLineEndings: true));

    $last = fn (array $segments) => $segments[count($segments) - 1];

    expect($last($comparing->segments($windows, $unix)))->toEqual(new Segment(Difference::IMPORTANT, 1, 1, 3, 3, isLineEnding: true))
        ->and($last(new Inline()->segments($windows, $unix)))->toEqual(new Segment(Difference::SAME, 1, 1, 3, 3, isLineEnding: true))
        ->and($last($comparing->segments($unix, $unix)))->toEqual(new Segment(Difference::SAME, 3, 3, 3, 3, isLineEnding: true))
        ->and($last($comparing->segments($windows, null)))->toEqual(new Segment(Difference::SAME, 1, 1, 0, 0, isLineEnding: true))
        ->and($comparing->segments(new Line('', LineEnding::UNIX), new Line('')))->toEqual([new Segment(Difference::IMPORTANT, 0, 0, 0, 0, isLineEnding: true)]);
});

it('takes whitespace as important where it is set so', function () {
    expect(segmentTexts(' a', 'a', new Settings(new Importance(leadingWhitespace: true))))->toBe([
        ['important', ' ', ''],
        ['same', 'a', 'a'],
    ]);
});

it('looks at the beginning of a very long line only', function () {
    $segments = new Inline(limit: 8)->segments(new Line('aaaaaaaaXXXX'), new Line('aaaaaaaaYYYY'));

    expect($segments)->toEqual([
        new Segment(Difference::SAME, 0, 8, 0, 8, CharacterClass::OTHER, CharacterClass::OTHER),
        new Segment(Difference::SAME, 12, 12, 12, 12, isLineEnding: true),
    ]);
});

it('covers every character of both lines exactly once', function () {
    $random = Tests\Fixtures\Alignments::seeded(31);
    $character = fn () => ['a', 'b', ' ', 'c', 'A', 'B', "\t", 'é', '='][$random->getInt(0, 8)];

    foreach ([new Settings, new Settings(new Importance(caseSensitive: false)), new Settings(new Importance(leadingWhitespace: true, embeddedWhitespace: true))] as $settings) {
        for ($round = 0; $round < 300; $round++) {
            $left = implode('', array_map($character, array_fill(0, $random->getInt(0, 14), null)));
            $right = implode('', array_map($character, array_fill(0, $random->getInt(0, 14), null)));
            $mine = $theirs = 0;

            foreach (array_slice(new Inline($settings)->segments(new Line($left), new Line($right)), 0, -1) as $segment) {
                expect([$segment->leftStart, $segment->rightStart])->toBe([$mine, $theirs], json_encode([$left, $right]));

                $mine = $segment->leftEnd;
                $theirs = $segment->rightEnd;

                if ($segment->difference === Difference::SAME) {
                    expect(substr($left, $segment->leftStart, $mine - $segment->leftStart))
                        ->toBe(substr($right, $segment->rightStart, $theirs - $segment->rightStart));
                }
            }

            expect([$mine, $theirs])->toBe([strlen($left), strlen($right)], json_encode([$left, $right]));
        }
    }
});

it('refuses a row without lines', function () {
    new Inline()->segments(null, null);
})->throws(InvalidArgumentException::class);
