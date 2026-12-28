<?php

use App\Text\Importance;
use App\Text\Settings;
use Tests\Fixtures\Alignments;

it('pairs identical files line for line in one block', function () {
    $lines = ['<?php', '', 'function a() {', "\treturn 1;", '}', ''];

    expect(Alignments::shape(Alignments::blocks($lines, $lines)))->toBe(['paired 6']);
});

it('pairs lines that differ only in what is unimportant', function () {
    expect(Alignments::rows(['if ($a) {', "\treturn;", '}'], ['if ($a) {', '    return;  ', '}']))->toBe([[0, 0], [1, 1], [2, 2]])
        ->and(Alignments::rows(['$Foo'], ['$foo'], new Settings(new Importance(caseSensitive: false))))->toBe([[0, 0]]);
});

it('walks files that differ only in blank lines to the end', function () {
    expect(Alignments::rows(['a();', '', 'b();', 'c();'], ['a();', 'b();', '', 'c();']))->toBe([
        [0, 0], [1, null], [2, 1], [null, 2], [3, 3],
    ]);
});

it('pairs matching blank lines on the walk only while nothing is waiting', function () {
    expect(Alignments::rows(['a();', '', 'b();'], ['a();', '', 'b();']))->toBe([[0, 0], [1, 1], [2, 2]])
        ->and(Alignments::rows(['a();', '', '', 'b();'], ['a();', '  ', '', 'b();']))->toBe([[0, 0], [1, 1], [2, 2], [3, 3]])
        ->and(Alignments::rows(['a();', ' ', '', 'b();'], ['a();', '', 'b();']))->toBe([[0, 0], [1, null], [2, 1], [3, 2]]);
});

it('ends the walk at the first unimportant line with no counterpart when orphans are always important', function () {
    $left = ['', 'a();', 'end();'];
    $right = ['a();', '', 'a();', 'end();'];

    expect(Alignments::rows($left, $right))->toBe([[0, null], [1, 0], [null, 1], [null, 2], [2, 3]])
        ->and(Alignments::rows($left, $right, new Settings(orphansAlwaysImportant: true)))->toBe([[null, 0], [0, 1], [1, 2], [2, 3]]);
});

it('gives the lines of the one side that has any left as orphans in blocks of up to 200', function () {
    $more = Alignments::lines('more', 450);

    expect(Alignments::shape(Alignments::blocks(['a();'], ['a();', ...$more])))->toBe(['paired 1', 'right_only 200', 'right_only 200', 'right_only 50'])
        ->and(Alignments::shape(Alignments::blocks(['a();', ...$more], ['a();'])))->toBe(['paired 1', 'left_only 200', 'left_only 200', 'left_only 50'])
        ->and(Alignments::shape(Alignments::blocks(['a();', ...array_slice($more, 0, 200)], ['a();'])))->toBe(['paired 1', 'left_only 200']);
});

it('does not take seven matching important lines as an anchor, and takes eight', function (int $lines, array $shape) {
    $run = Alignments::lines('anchor', $lines);
    $spread = Alignments::lines('spread', 12);
    $left = [...$run, ...Alignments::interleaved($spread, Alignments::lines('left', 12))];
    $right = [...Alignments::interleaved($spread, Alignments::lines('right', 12)), ...$run];

    expect(Alignments::shape(Alignments::blocks($left, $right)))->toBe($shape);
})->with([
    'seven: the spread lines, worth more together, are paired' => [7, ['left_only 7', 'paired 24', 'right_only 7']],
    'eight: the run is an anchor and nothing may cross it' => [8, ['right_only 24', 'paired 8', 'left_only 24']],
]);

it('stops the search of a window at a run of seventy-two important lines', function (int $lines, array $shape) {
    $near = Alignments::lines('near', $lines);
    $heavy = Alignments::lines('heavy', 100);
    $left = [...$near, ...Alignments::lines('pad', 40), ...$heavy];
    $right = [...$heavy, ...$near];

    expect(Alignments::shape(Alignments::blocks($left, $right)))->toBe($shape);
})->with([
    'seventy-one: the heavier run further off is found and taken' => [71, ['left_only 111', 'paired 100', 'right_only 71']],
    'seventy-two: the nearer run is good enough' => [72, ['right_only 100', 'paired 72', 'left_only 140']],
]);

it('carries a good-enough run on past the window for as long as it matches', function () {
    $shared = Alignments::lines('shared', 300);
    $blocks = Alignments::blocks(['old();', ...$shared, 'end();'], ['new();', ...$shared, 'end();'], new Settings(skewTolerance: 100));

    expect(Alignments::shape($blocks))->toBe(['paired 1', 'paired 301']);
});

it('takes the heavier of two runs that cross, and on equal scores the one that starts earlier on the right', function (int $first, int $second, array $shape) {
    $one = Alignments::lines('one', $first);
    $other = Alignments::lines('other', $second);

    expect(Alignments::shape(Alignments::blocks([...$one, ...$other], [...$other, ...$one])))->toBe($shape);
})->with([
    'the first is heavier' => [9, 8, ['right_only 8', 'paired 9', 'left_only 8']],
    'the second is heavier' => [8, 9, ['left_only 8', 'paired 9', 'right_only 8']],
    'equal' => [8, 8, ['left_only 8', 'paired 8', 'right_only 8']],
]);

it('fills a window that has no anchor by closeness alone', function () {
    expect(Alignments::texts(
        ['$name = load();', 'return $name;'],
        ['log($name);', '$name = load($id);', 'return $names;'],
    ))->toBe([
        [null, 'log($name);'],
        ['$name = load();', '$name = load($id);'],
        ['return $name;', 'return $names;'],
    ]);
});

it('keeps the alignment across windows when a run goes on past the edge of one', function () {
    $shared = Alignments::lines('shared', 30);
    $rows = Alignments::rows(['x1();', 'x2();', ...$shared], $shared, new Settings(skewTolerance: 10));

    expect($rows)->toBe([[0, null], [1, null], ...array_map(fn (int $line) => [$line + 2, $line], range(0, 29))]);
});

it('loses the alignment behind an insertion longer than the skew tolerance', function (int $skew, int $found) {
    $shared = Alignments::lines('shared', 40);
    $left = [...Alignments::lines('inserted', 60), ...$shared];
    $rows = Alignments::texts($left, $shared, new Settings(skewTolerance: $skew));

    expect(count(array_filter($rows, fn (array $row) => $row[0] === $row[1])))->toBe($found);
})->with([
    'a skew of 50 lines does not reach the match' => [50, 0],
    'a skew of 100 lines does' => [100, 40],
]);

it('pairs no lines that do not match when differences are never aligned', function () {
    $never = new Settings(neverAlignDifferences: true);

    expect(Alignments::texts(['a();', 'old();', 'b();'], ['a();', 'new();', 'b();'], $never))->toBe([
        ['a();', 'a();'], ['old();', null], [null, 'new();'], ['b();', 'b();'],
    ]);
});

it('aligns an empty side', function () {
    expect(Alignments::blocks([], []))->toBe([])
        ->and(Alignments::shape(Alignments::blocks(['a();', 'b();'], [])))->toBe(['left_only 2'])
        ->and(Alignments::shape(Alignments::blocks([], ['a();'])))->toBe(['right_only 1']);
});
