<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Alignment\Block;
use App\Text\Alignment\BlockKind;
use App\Text\Alignment\Input;
use App\Text\LineKey;
use App\Text\Settings;
use Tests\Fixtures\Alignments;

dataset('modes', [
    'standard' => [AlignmentMode::STANDARD],
    'patience' => [AlignmentMode::PATIENCE],
    'Myers' => [AlignmentMode::MYERS],
    'unaligned' => [AlignmentMode::UNALIGNED],
]);

dataset('ways', [
    'the defaults' => [new Settings],
    'closeness off' => [new Settings(closenessMatching: false)],
    'never align' => [new Settings(neverAlignDifferences: true)],
    'orphans always important' => [new Settings(orphansAlwaysImportant: true)],
    'a skew of three lines' => [new Settings(skewTolerance: 3)],
    'a skew of nine lines, closeness off' => [new Settings(skewTolerance: 9, closenessMatching: false)],
]);

it('holds every line of each side exactly once and in order', function (AlignmentMode $mode, Settings $settings) {
    $random = Alignments::seeded(101);
    $settings = $settings->with(alignment: $mode);

    for ($round = 0; $round < 120; $round++) {
        $left = Alignments::randomLines($random, 40, $random->getInt(1, 12));
        $right = $round % 3 === 0 ? Alignments::randomLines($random, 40, 6) : Alignments::edited($random, $left, $random->getInt(0, 8));

        expect(Alignments::fault(Alignments::blocks($left, $right, $settings), count($left), count($right)))
            ->toBeNull('round '.$round.': '.json_encode([$left, $right]));
    }
})->with('modes')->with('ways');

it('holds every line once when runs are anchors in small files too', function (AlignmentMode $mode, int $skew) {
    $random = Alignments::seeded(202);
    $settings = new Settings(alignment: $mode, skewTolerance: $skew);

    for ($round = 0; $round < 60; $round++) {
        $left = Alignments::lines('line', $random->getInt(20, 120));

        for ($moves = $random->getInt(0, 3); $moves > 0; $moves--) {
            $moved = array_splice($left, $random->getInt(0, count($left) - 1), $random->getInt(1, 30));
            array_splice($left, $random->getInt(0, count($left)), 0, $moved);
        }

        $right = Alignments::edited($random, Alignments::lines('line', $random->getInt(20, 120)), $random->getInt(0, 6));

        expect(Alignments::fault(Alignments::blocks($left, $right, $settings), count($left), count($right)))
            ->toBeNull('round '.$round.': '.json_encode([$left, $right]));
    }
})->with('modes')->with([[2_000], [25], [10], [1]]);

it('gives only rows of the same line for identical files', function (AlignmentMode $mode, Settings $settings) {
    $random = Alignments::seeded(303);

    for ($round = 0; $round < 40; $round++) {
        $lines = Alignments::randomLines($random, 60, 5);

        expect(Alignments::rows($lines, $lines, $settings->with(alignment: $mode)))
            ->toBe(array_map(fn (int $line) => [$line, $line], array_keys($lines)));
    }
})->with('modes')->with('ways');

it('gives only orphans for a file against no lines at all', function (AlignmentMode $mode, Settings $settings) {
    $random = Alignments::seeded(404);

    for ($round = 0; $round < 20; $round++) {
        $lines = Alignments::randomLines($random, 500, 5);
        $settings = $settings->with(alignment: $mode);

        expect(Alignments::rows($lines, [], $settings))->toBe(array_map(fn (int $line) => [$line, null], array_keys($lines)))
            ->and(Alignments::rows([], $lines, $settings))->toBe(array_map(fn (int $line) => [null, $line], array_keys($lines)));
    }
})->with('modes')->with('ways');

it('never pairs lines that do not match when differences are never aligned', function (AlignmentMode $mode, bool $closeness) {
    $random = Alignments::seeded(505);
    $settings = new Settings(alignment: $mode, closenessMatching: $closeness, neverAlignDifferences: true);

    for ($round = 0; $round < 120; $round++) {
        $left = Alignments::randomLines($random, 40, $random->getInt(1, 12));
        $right = $round % 2 === 0 ? Alignments::randomLines($random, 40, 6) : Alignments::edited($random, $left, 6);

        foreach (Alignments::rows($left, $right, $settings) as [$mine, $theirs]) {
            if (! is_null($mine) && ! is_null($theirs)) {
                expect(LineKey::of($left[$mine], $settings->importance)->matches(LineKey::of($right[$theirs], $settings->importance)))
                    ->toBeTrue('round '.$round.': '.json_encode([$left, $right]));
            }
        }
    }
})->with('modes')->with([[true], [false]]);

it('mirrors the rows of files that differ only in unimportant lines when the sides are swapped', function (AlignmentMode $mode) {
    $random = Alignments::seeded(606);
    $settings = new Settings(alignment: $mode);

    for ($round = 0; $round < 60; $round++) {
        $left = $right = [];

        foreach (Alignments::lines('line', $random->getInt(1, 30)) as $line) {
            $left = [...$left, ...array_fill(0, $random->getInt(0, 4) === 0 ? $random->getInt(1, 2) : 0, ''), $line];
            $right = [...$right, ...array_fill(0, $random->getInt(0, 4) === 0 ? 1 : 0, '  '), $line];
        }

        $mirrored = array_map(fn (array $row) => [$row[1], $row[0]], Alignments::rows($right, $left, $settings));

        expect(Alignments::rows($left, $right, $settings))->toBe($mirrored, 'round '.$round.': '.json_encode([$left, $right]));
    }
})->with([
    'standard' => [AlignmentMode::STANDARD],
    'patience' => [AlignmentMode::PATIENCE],
    'unaligned' => [AlignmentMode::UNALIGNED],
]);

it('keeps as many lines under Myers whichever side is left', function () {
    $random = Alignments::seeded(707);
    $settings = new Settings(alignment: AlignmentMode::MYERS, neverAlignDifferences: true);
    $paired = fn (array $blocks) => array_sum(array_map(fn (Block $block) => $block->kind === BlockKind::PAIRED ? $block->count : 0, $blocks));

    for ($round = 0; $round < 80; $round++) {
        $left = Alignments::randomLines($random, 40, 6);
        $right = Alignments::randomLines($random, 40, 6);

        expect($paired(Alignments::blocks($left, $right, $settings)))->toBe($paired(Alignments::blocks($right, $left, $settings)));
    }
});

it('hands blocks over as they are decided, so a caller can stop early', function (AlignmentMode $mode) {
    $shared = Alignments::lines('shared', 400);
    $left = [...$shared, 'old();', ...Alignments::lines('left', 300)];
    $right = [...$shared, 'new();', ...Alignments::lines('right', 300)];
    $blocks = $mode->aligner()->align(Input::ofTexts($left, $right, new Settings(skewTolerance: 50)));

    expect($blocks->current())->toEqual(Block::paired(0, 0, 400));
})->with([
    'standard' => [AlignmentMode::STANDARD],
    'patience' => [AlignmentMode::PATIENCE],
    'unaligned' => [AlignmentMode::UNALIGNED],
]);

it('gives numbers to key texts by the text, so lines whose hashes collide do not match', function () {
    expect(crc32('plumless'))->toBe(crc32('buckeroo'));

    foreach (AlignmentMode::cases() as $mode) {
        expect(Alignments::rows(['a();', 'plumless', 'b();'], ['a();', 'buckeroo', 'b();'], new Settings(alignment: $mode, neverAlignDifferences: true)))
            ->toBe([[0, 0], [1, null], [null, 1], [2, 2]]);
    }
});

it('tells key texts apart that are numbers written differently', function () {
    $input = Input::ofTexts(['10', '1e1', '010', ' 10'], ['10.0', '10'])->reachEnd();

    expect($input->left->ids)->toBe([0, 1, 2, 0])
        ->and($input->right->ids)->toBe([3, 0]);
});
