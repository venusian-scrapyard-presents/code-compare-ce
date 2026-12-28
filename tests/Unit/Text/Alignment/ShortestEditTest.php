<?php

use App\Text\Alignment\ShortestEdit;
use Tests\Fixtures\Alignments;

/**
 * The most elements two sequences can keep in common and in order, by the textbook table.
 */
function longestCommon(array $first, array $second): int
{
    $above = array_fill(0, count($second) + 1, 0);

    foreach ($first as $one) {
        $row = [0];

        foreach ($second as $column => $other) {
            $row[] = $one === $other ? $above[$column] + 1 : max($above[$column + 1], $row[$column]);
        }

        $above = $row;
    }

    return $above[count($second)];
}

it('keeps the stretches two sequences share', function (array $first, array $second, array $kept) {
    expect(ShortestEdit::kept($first, $second))->toBe($kept);
})->with([
    'the same' => [[1, 2, 3], [1, 2, 3], [[0, 0, 3]]],
    'nothing shared' => [[1, 2], [3, 4, 5], []],
    'both empty' => [[], [], []],
    'one empty' => [[1, 2], [], []],
    'one removed' => [[1, 2, 3], [1, 3], [[0, 0, 1], [2, 1, 1]]],
    'one added at the end' => [[1, 2], [1, 2, 3], [[0, 0, 2]]],
    'one changed' => [[1, 2, 3], [1, 9, 3], [[0, 0, 1], [2, 2, 1]]],
    'the example of the paper, by one of its shortest edits' => [[1, 2, 3, 1, 2, 2, 1], [3, 2, 1, 2, 1, 3], [[1, 1, 1], [3, 2, 2], [6, 4, 1]]],
]);

it('keeps as much as can be kept, in order, and only what is equal', function () {
    $random = Alignments::seeded(7);

    for ($round = 0; $round < 3_000; $round++) {
        $different = $random->getInt(1, 5);
        $first = array_map(fn () => $random->getInt(0, $different), array_fill(0, $random->getInt(0, 16), null));
        $second = array_map(fn () => $random->getInt(0, $different), array_fill(0, $random->getInt(0, 16), null));
        $at = $otherAt = $total = 0;

        foreach (ShortestEdit::kept($first, $second) as [$start, $otherStart, $length]) {
            expect($start)->toBeGreaterThanOrEqual($at)
                ->and($otherStart)->toBeGreaterThanOrEqual($otherAt)
                ->and($length)->toBeGreaterThan(0)
                ->and(array_slice($first, $start, $length))->toBe(array_slice($second, $otherStart, $length));

            $at = $start + $length;
            $otherAt = $otherStart + $length;
            $total += $length;
        }

        expect($at)->toBeLessThanOrEqual(count($first))
            ->and($otherAt)->toBeLessThanOrEqual(count($second))
            ->and($total)->toBe(longestCommon($first, $second), 'round '.$round.': '.json_encode([$first, $second]));
    }
});

it('handles long sequences with few changes and with nothing shared', function () {
    $first = range(1, 20_000);
    $second = $first;
    array_splice($second, 15_000, 1);
    array_splice($second, 5_000, 0, [-1, -2]);

    expect(ShortestEdit::kept($first, $second))->toBe([[0, 0, 5_000], [5_000, 5_002, 10_000], [15_001, 15_002, 4_999]])
        ->and(ShortestEdit::kept(range(1, 300), range(1_001, 1_400)))->toBe([]);
});
