<?php

use App\Text\Alignment\Closeness;
use App\Text\Alignment\Input;
use App\Text\Importance;
use App\Text\Settings;
use Tests\Fixtures\Alignments;

it('scores the test vectors', function (string $left, string $right, int $on, int $off, int $never) {
    expect(Closeness::of($left, $right))->toBe($on)
        ->and(Closeness::of($left, $right, new Settings(closenessMatching: false)))->toBe($off)
        ->and(Closeness::of($left, $right, new Settings(neverAlignDifferences: true)))->toBe($never);
})->with([
    ['$total=0;', '$total=1;', 16, -18, -5_000],
    ['abc', 'xyz', -25, -18, -5_000],
    ['$total=0;', '}', -40, -18, -5_000],
    ['foo', '', -13, -18, -5_000],
]);

it('scores lines that match by their weights, less one when their lengths differ', function (string $left, string $right, int $score) {
    expect(Closeness::of($left, $right))->toBe($score)
        ->and(Closeness::of($left, $right, new Settings(closenessMatching: false)))->toBe($score)
        ->and(Closeness::of($left, $right, new Settings(neverAlignDifferences: true)))->toBe($score);
})->with([
    'two important lines' => ['$a = 1;', '$a = 1;', 280],
    'two important lines of different length' => ['$a = 1;', "\t\$a = 1;", 279],
    'different text of the same length' => ['$a = 1;', '$a=1;  ', 280],
    'two blank lines' => ['  ', '  ', 124],
    'two empty lines' => ['', '', -10],
]);

it('counts length in characters when it tells matching lines apart', function () {
    $ignoringCase = new Settings(new Importance(caseSensitive: false));

    expect(Closeness::of('straße', 'STRAßE', $ignoringCase))->toBe(280)
        ->and(Closeness::of('ǆ', 'ǅ', $ignoringCase))->toBe(280);
});

it('holds a line against an empty line between -40 and -11', function (string $text, int $score) {
    expect(Closeness::of($text, ''))->toBe($score)
        ->and(Closeness::of('', $text))->toBe($score);
})->with([
    'one character' => ['a', -11],
    'two characters' => ['ab', -11],
    'three characters' => ['abc', -13],
    'nine characters' => ['abcdefghi', -37],
    'ten characters' => ['abcdefghij', -40],
    'a long line' => [str_repeat('x', 500), -40],
    'a blank line, by all of its text' => ['  ', -11],
    'only the important characters count' => ['    abc    ', -13],
]);

it('scores lines that do not match by the bytes they share', function (string $left, string $right, int $score) {
    expect(Closeness::of($left, $right))->toBe($score);
})->with([
    'nothing shared' => ['ab', 'xy', -17],
    'exactly a third of the combined length shared' => ['abcdef', 'abcdxy', -1],
    'just more than a third' => ['abcde', 'abcdx', 10],
    'rounded down' => ['$total=0;', '$total=1;', 16],
    'one line inside a much longer one' => ['abc', 'abcdefgh', -9],
    'all of the shorter line shared' => ['abc', 'abcd', 16],
    'never below -40' => ['abcdefghijkl', 'mnopqrstuvwx', -40],
    'the same characters in another order score the most' => ['abc', 'cba', 25],
    'repeats count as often as both have them' => ['aaab', 'aacd', -9],
    'whitespace that is not important is left out' => ['  $a = 1;', '$b=1;', 10],
    'a blank line counts with all of its text' => ['   ', "\t\t\t", -25],
    'bytes, not characters: accented letters share a lead byte' => ['é', 'è', -5],
]);

it('reaches 25 at most', function () {
    $random = Alignments::seeded(3);

    for ($round = 0; $round < 300; $round++) {
        $left = $random->getBytesFromString('abcde', $random->getInt(1, 12));
        $right = $random->getBytesFromString('abcde', $random->getInt(1, 12));

        expect(Closeness::of($left, $right))->toBeLessThanOrEqual($left === $right ? 280 : 25)->toBeGreaterThanOrEqual(-40);
    }
});

it('takes the bytes in their own letter case when case does not count', function () {
    $ignoringCase = new Settings(new Importance(caseSensitive: false));

    expect(Closeness::of('ABC', 'abd', $ignoringCase))->toBe(-25)
        ->and(Closeness::of('abc', 'abd', $ignoringCase))->toBe(-1)
        ->and(Closeness::of('ABC', 'abc', $ignoringCase))->toBe(280);
});

it('counts shared bytes to the same score whichever way the lines of a region are held', function () {
    $random = Alignments::seeded(13);

    for ($round = 0; $round < 40; $round++) {
        $left = [...Alignments::randomLines($random, 12), str_repeat('=', $random->getInt(0, 40)).'x'];
        $right = [...Alignments::randomLines($random, 12), 'x'.str_repeat('=', $random->getInt(0, 40)), 'été'];
        $input = Input::ofTexts($left, $right);

        $marked = iterator_to_array(new Closeness($input)->rows(0, count($left), 0, count($right)));
        $keyed = iterator_to_array(new Closeness($input, widest: 0)->rows(0, count($left), 0, count($right)));
        $narrow = iterator_to_array(new Closeness($input, widest: 30)->rows(0, count($left), 0, count($right)));

        expect($keyed)->toBe($marked)
            ->and($narrow)->toBe($marked)
            ->and(array_keys($marked))->toBe(array_reverse(array_keys($left)));
    }
});

it('scores a line of any length', function () {
    $long = str_repeat('ab', 50_000);

    expect(Closeness::of($long, $long.'c'))->toBe(24)
        ->and(Closeness::of($long, 'ab'))->toBe(-40)
        ->and(Closeness::of($long, str_repeat('ba', 50_000)))->toBe(25);
});

it('is the same from either side', function () {
    $random = Alignments::seeded(5);

    foreach ([new Settings, new Settings(closenessMatching: false), new Settings(neverAlignDifferences: true)] as $settings) {
        for ($round = 0; $round < 200; $round++) {
            $left = Alignments::randomLines($random, 1)[0] ?? '';
            $right = Alignments::randomLines($random, 1)[0] ?? '';

            expect(Closeness::of($left, $right, $settings))->toBe(Closeness::of($right, $left, $settings));
        }
    }
});

it('leaves two lone lines and the worst pair level, so one changed line shares a row with its replacement', function () {
    expect(Alignments::rows(['$total=0;'], ['}']))->toBe([[0, 0]])
        ->and(Alignments::rows(['$total=0;'], ['}'], new Settings(closenessMatching: false)))->toBe([[0, 0]])
        ->and(Alignments::rows(['$total=0;'], ['}'], new Settings(neverAlignDifferences: true)))->toBe([[0, null], [null, 0]]);
});
