<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Alignment\Block;
use App\Text\Alignment\Closeness;
use App\Text\Alignment\GapFiller;
use App\Text\Alignment\Input;
use App\Text\Alignment\Tuning;
use App\Text\Alignment\Windows;
use App\Text\Settings;

/*
 * Aligning lets go of the lines it is done with. The rows must be those of aligning everything in one go.
 */

/**
 * @param  list<string>  $left
 * @param  list<string>  $right
 * @return list<array{int|null, int|null}>
 */
function rowsInParts(array $left, array $right, Settings $settings, int $linesAtATime): array
{
    $whole = Input::ofTexts($left, $right, $settings);
    $input = new Input($whole->left, $whole->right, $settings, new Tuning(linesAtATime: $linesAtATime));

    return array_merge(...array_map(fn (Block $block) => $block->rows(), iterator_to_array($settings->alignment->aligner()->align($input), false)));
}

/**
 * Lines of which some come often, some are empty, and the right side has many of its own.
 *
 * @return array{list<string>, list<string>}
 */
function editedLines(int $seed, int $count): array
{
    mt_srand($seed);
    $left = $right = [];

    for ($number = 0; $number < $count; $number++) {
        $line = ['', '  ', '}', "line({$number});", "line({$number});", "line({$number});"][mt_rand(0, 5)];
        $kind = mt_rand(0, 40);
        $left = $kind === 0 ? $left : [...$left, $line];
        $right = match ($kind) {
            1 => $right,
            2 => [...$right, 'other();'],
            3 => [...$right, 'new();', '', $line],
            default => [...$right, $line],
        };
    }

    return [$left, $right];
}

it('comes to the same rows however often it begins anew', function (int $seed, AlignmentMode $mode, int $skew) {
    [$left, $right] = editedLines($seed, 900);
    $settings = new Settings(alignment: $mode, skewTolerance: $skew);
    $whole = rowsInParts($left, $right, $settings, 1_000_000);

    foreach ([10, 75, 300] as $linesAtATime) {
        expect(rowsInParts($left, $right, $settings, $linesAtATime))->toBe($whole);
    }
})->with([1, 2, 3, 4])->with([AlignmentMode::STANDARD, AlignmentMode::UNALIGNED])->with([40, 2_000]);

it('begins anew in a walk over lines that match, and over unimportant ones that have no counterpart', function () {
    $lines = array_map(fn (int $number) => "line({$number});", range(1, 9_000));
    $right = $lines;
    array_splice($right, 4_500, 0, ['', '']);
    $settings = new Settings;

    expect(rowsInParts($lines, $right, $settings, 100))->toBe(rowsInParts($lines, $right, $settings, 1_000_000));
});

it('leaves the lines both begin with out, and pairs the rest as before', function (AlignmentMode $mode) {
    [$left, $right] = editedLines(7, 400);
    $same = array_map(fn (int $number) => "same({$number});", range(1, 50));
    $settings = new Settings(alignment: $mode);
    $rows = array_slice(rowsInParts([...$same, ...$left], [...$same, ...$right], $settings, 1_000_000), 50);

    expect(rowsInParts($left, $right, $settings, 1_000_000))
        ->toBe(array_map(fn (array $row) => array_map(fn (?int $line) => is_null($line) ? null : $line - 50, $row), $rows));
})->with(AlignmentMode::cases());

it('aligns a region above one it aligned before as if it came first', function () {
    $lines = array_map(fn (int $number) => "line({$number});", range(1, 400));
    $input = Input::ofTexts($lines, ['first();', ...$lines]);
    $windows = new Windows($input, new GapFiller($input, new Closeness($input)), 50);
    $rows = fn (int $from, int $to): array => array_merge(...array_map(fn (Block $block) => $block->rows(), iterator_to_array($windows->align($from, $to, $from, $to), false)));
    $above = $rows(0, 100);
    $rows(200, 400);

    expect($rows(0, 100))->toBe($above)->and($above[1])->toBe([0, 1]);
});
