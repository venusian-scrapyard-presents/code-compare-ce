<?php

use App\Folders\Listing;
use App\Folders\Pair;
use App\Folders\PairedBy;
use App\Folders\Pairing;
use App\Folders\Settings;
use App\Folders\Side;
use Tests\Fixtures\MemoryFolders;

/**
 * Each pair as `left|right`, with nothing on the side that has no entry.
 */
function pairsOf(array $left, array $right, bool $caseSensitive = false, Settings $settings = new Settings): array
{
    $pairs = array_map(
        fn (Pair $pair) => $pair->left?->name.'|'.$pair->right?->name,
        (new Pairing($settings))->pair(
            MemoryFolders::level($left, caseSensitive: $caseSensitive),
            MemoryFolders::level($right, caseSensitive: $caseSensitive),
        ),
    );

    sort($pairs, SORT_STRING);

    return $pairs;
}

it('pairs names that differ only in case when the locations ignore case', function () {
    expect(pairsOf(['a.txt' => '1'], ['A.TXT' => '1']))->toBe(['a.txt|A.TXT'])
        ->and(pairsOf(['é.txt' => '1'], ['É.TXT' => '1']))->toBe(['é.txt|É.TXT']);
});

it('leaves names that differ only in case unpaired when the locations are case-sensitive', function () {
    expect(pairsOf(['a.txt' => '1'], ['A.TXT' => '1'], caseSensitive: true))->toBe(['a.txt|', '|A.TXT']);
});

it('ignores case when only one of the two locations is case-sensitive', function () {
    $pairs = (new Pairing(new Settings))->pair(
        MemoryFolders::level(['a.txt' => '1'], caseSensitive: true),
        MemoryFolders::level(['A.TXT' => '1'], caseSensitive: false),
    );

    expect($pairs)->toHaveCount(1);
});

it('goes along with the other side when one side cannot show whether case matters', function (?bool $left, ?bool $right, bool $apart) {
    expect(Listing::tellCaseApart(new Listing('/l', [], caseSensitive: $left), new Listing('/r', [], caseSensitive: $right)))
        ->toBe($apart)
        ->and(Listing::tellCaseApart(null, new Listing('/r', [], caseSensitive: true)))->toBeTrue();
})->with([
    [true, true, true],
    [true, null, true],
    [null, true, true],
    [true, false, false],
    [null, false, false],
    [null, null, false],
]);

it('never pairs a file with a folder',function (bool $caseSensitive) {
    expect(pairsOf(['build' => '1'], ['build' => []], $caseSensitive))->toBe(['build|', '|build']);
})->with([true, false]);

it('never pairs a link with something that is not a link', function () {
    expect(pairsOf(['a' => '->x', 'b' => '->x'], ['a' => '1', 'b' => []]))->toBe(['a|', 'b|', '|a', '|b'])
        ->and(pairsOf(['a' => '->x'], ['a' => '->y']))->toBe(['a|a']);
});

it('pairs the identical name first when several names differ only in case', function () {
    expect(pairsOf(['x.txt' => '1', 'X.txt' => '1'], ['X.txt' => '1']))->toBe(['X.txt|X.txt', 'x.txt|']);
});

it('pairs what is left of several candidates in order, within each kind', function () {
    expect(pairsOf(
        ['README' => '1', 'Readme' => '1', 'readme' => []],
        ['rEADME' => '1', 'readmE' => [], 'reAdme' => '1', 'readMe' => '1'],
    ))->toBe(['README|rEADME', 'Readme|reAdme', 'readme|readmE', '|readMe']);
});

it('pairs composed and decomposed forms of a name', function (bool $caseSensitive) {
    $composed = "\u{E9}.txt";
    $decomposed = "e\u{301}.txt";

    $pairs = (new Pairing(new Settings))->pair(
        MemoryFolders::level([$composed => '1'], caseSensitive: $caseSensitive),
        MemoryFolders::level([$decomposed => '1'], caseSensitive: $caseSensitive),
    );

    expect($pairs)->toHaveCount(1)
        ->and($pairs[0]->by)->toBe(PairedBy::UNICODE_FORM);
})->with([true, false]);

it('pairs by the same bytes before it pairs by Unicode form', function () {
    $composed = "\u{E9}";
    $decomposed = "e\u{301}";

    expect(pairsOf([$composed => '1', $decomposed => '1'], [$decomposed => '1']))
        ->toEqualCanonicalizing(["{$decomposed}|{$decomposed}", "{$composed}|"]);
});

it('ignores extensions only when asked to, and never for folders', function () {
    $left = ['notes.txt' => '1', 'pack.v1' => [], '.env' => '1'];
    $right = ['notes.md' => '1', 'pack.v2' => [], '.git' => '1'];

    expect(pairsOf($left, $right))->toHaveCount(6)
        ->and(pairsOf($left, $right, settings: new Settings(ignoreExtensions: true)))
        ->toBe(['.env|', 'notes.txt|notes.md', 'pack.v1|', '|.git', '|pack.v2']);
});

it('prefers the same name over the same name without its extension', function () {
    expect(pairsOf(['a.js' => '1', 'a.ts' => '1'], ['a.ts' => '1'], settings: new Settings(ignoreExtensions: true)))
        ->toBe(['a.js|', 'a.ts|a.ts']);
});

it('does not mistake two unreadable names for each other', function () {
    expect(pairsOf(["a\xFF" => '1'], ["a\xFE" => '1']))->toHaveCount(2);
});

it('makes everything in a one-sided folder one-sided', function () {
    $pairs = (new Pairing(new Settings))->pair(null, MemoryFolders::level(['a' => '1', 'b' => []]));

    expect($pairs)->toHaveCount(2)
        ->and($pairs[0]->onlySide())->toBe(Side::RIGHT)
        ->and($pairs[1]->onlySide())->toBe(Side::RIGHT);
});
