<?php

use App\Text\Alignment\Block;
use App\Text\Alignment\Closeness;
use App\Text\Alignment\GapFiller;
use App\Text\Alignment\Input;
use App\Text\Settings;
use Tests\Fixtures\Alignments;

/**
 * @return list<array{string|null, string|null}>
 */
function filledRows(array $left, array $right, Settings $settings = new Settings): array
{
    $input = Input::ofTexts($left, $right, $settings);
    $blocks = new GapFiller($input, new Closeness($input))->fill(0, count($left), 0, count($right));

    return array_map(
        fn (array $row) => [is_null($row[0]) ? null : $left[$row[0]], is_null($row[1]) ? null : $right[$row[1]]],
        array_merge([], ...array_map(fn (Block $block) => $block->rows(), $blocks)),
    );
}

it('aligns the three-line example', function (Settings $settings, array $between) {
    $rows = Alignments::texts(
        ['$a=1;', '$count=0;', '$b=2;'],
        ['$a=1;', '$log=true;', '$count=1;', '$b=2;'],
        $settings,
    );

    expect($rows)->toBe([['$a=1;', '$a=1;'], ...$between, ['$b=2;', '$b=2;']]);
})->with([
    'closeness on' => [new Settings, [[null, '$log=true;'], ['$count=0;', '$count=1;']]],
    'closeness off' => [new Settings(closenessMatching: false), [['$count=0;', '$log=true;'], [null, '$count=1;']]],
    'never align' => [new Settings(neverAlignDifferences: true), [['$count=0;', null], [null, '$log=true;'], [null, '$count=1;']]],
]);

it('pairs changed lines from the top when closeness is off, and leaves the rest as orphans', function () {
    $off = new Settings(closenessMatching: false);

    expect(filledRows(['a', 'b'], ['x', 'y', 'z'], $off))->toBe([['a', 'x'], ['b', 'y'], [null, 'z']])
        ->and(filledRows(['a', 'b', 'c'], ['x'], $off))->toBe([['a', 'x'], ['b', null], ['c', null]]);
});

it('pairs the lines that are most alike when closeness is on', function () {
    expect(filledRows(['$name = load();', 'return $name;'], ['log($name);', '$name = load($id);', 'return $names;']))->toBe([
        [null, 'log($name);'],
        ['$name = load();', '$name = load($id);'],
        ['return $name;', 'return $names;'],
    ]);
});

it('never forms a pair of lines that do not match when differences are never aligned', function () {
    $never = new Settings(neverAlignDifferences: true);

    expect(filledRows(['a', 'b'], ['x', 'y'], $never))->toBe([['a', null], ['b', null], [null, 'x'], [null, 'y']])
        ->and(filledRows(['a', 'same', 'b'], ['x', 'same'], $never))->toBe([['a', null], [null, 'x'], ['same', 'same'], ['b', null]]);
});

it('puts deleted lines before added ones on equal totals', function () {
    expect(filledRows(['a'], ['x'], new Settings(neverAlignDifferences: true)))->toBe([['a', null], [null, 'x']]);
});

it('pairs two empty lines, which is worth more than leaving both alone', function () {
    expect(filledRows([''], ['']))->toBe([['', '']])
        ->and(filledRows(['a', ''], ['', 'b'], new Settings(neverAlignDifferences: true)))->toBe([['a', null], ['', ''], [null, 'b']]);
});

it('makes orphans of the lines of a region whose other side is empty', function () {
    $input = Input::ofTexts(['a', 'b', 'c'], ['x']);
    $filler = new GapFiller($input, new Closeness($input));

    expect(Alignments::shape($filler->fill(0, 3, 1, 1)))->toBe(['left_only 3'])
        ->and(Alignments::shape($filler->fill(2, 2, 0, 1)))->toBe(['right_only 1'])
        ->and($filler->fill(1, 1, 1, 1))->toBe([]);
});

it('gathers rows of one kind into one block and places it in the files', function () {
    $input = Input::ofTexts(['skip', 'a', 'b', 'only'], ['skip', 'skip', 'a', 'b', 'more', 'more']);
    $blocks = new GapFiller($input, new Closeness($input))->fill(1, 4, 2, 6);

    expect(Alignments::shape($blocks))->toBe(['paired 3', 'right_only 1'])
        ->and([$blocks[0]->left, $blocks[0]->right])->toBe([1, 2])
        ->and([$blocks[1]->left, $blocks[1]->right])->toBe([4, 5]);
});

it('finds the highest total, and among equal totals pairs first, then leaves the left line alone', function (Settings $settings) {
    $random = Alignments::seeded(17);

    for ($round = 0; $round < 150; $round++) {
        $left = array_slice(Alignments::randomLines($random, 5, 3), 0, 5);
        $right = array_slice(Alignments::randomLines($random, 5, 3), 0, 5);

        if ($left === [] || $right === []) {
            continue;
        }

        $input = Input::ofTexts($left, $right, $settings);
        $closeness = new Closeness($input);

        $best = function (int $row, int $column) use (&$best, $closeness, $left, $right): array {
            if ($row === count($left) && $column === count($right)) {
                return [0, []];
            }

            $ways = [];

            if ($row < count($left) && $column < count($right)) {
                [$total, $rows] = $best($row + 1, $column + 1);
                $ways[] = [$total + $closeness->between($row, $column), [[$row, $column], ...$rows]];
            }

            if ($row < count($left)) {
                [$total, $rows] = $best($row + 1, $column);
                $ways[] = [$total - 20, [[$row, null], ...$rows]];
            }

            if ($column < count($right)) {
                [$total, $rows] = $best($row, $column + 1);
                $ways[] = [$total - 20, [[null, $column], ...$rows]];
            }

            return array_reduce($ways, fn (?array $kept, array $way) => is_null($kept) || $way[0] > $kept[0] ? $way : $kept);
        };

        $rows = array_merge([], ...array_map(
            fn (Block $block) => $block->rows(),
            new GapFiller($input, $closeness)->fill(0, count($left), 0, count($right)),
        ));

        expect($rows)->toBe($best(0, 0)[1], 'round '.$round.': '.json_encode([$left, $right]));
    }
})->with([
    'closeness on' => [new Settings],
    'closeness off' => [new Settings(closenessMatching: false)],
    'never align' => [new Settings(neverAlignDifferences: true)],
]);
