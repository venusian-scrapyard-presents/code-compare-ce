<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Alignment\Myers;
use App\Text\Alignment\Patience;
use App\Text\Alignment\Standard;
use App\Text\Alignment\Tuning;
use App\Text\Alignment\Unaligned;
use App\Text\Settings;

it('aligns a new comparison the specified way', function () {
    $settings = new Settings;

    expect($settings->alignment)->toBe(AlignmentMode::STANDARD)
        ->and($settings->skewTolerance)->toBe(2_000)
        ->and($settings->closenessMatching)->toBeTrue()
        ->and($settings->neverAlignDifferences)->toBeFalse()
        ->and($settings->orphansAlwaysImportant)->toBeFalse();
});

it('gives a copy with alignment settings changed', function () {
    $settings = new Settings;
    $changed = $settings->with(alignment: AlignmentMode::PATIENCE, skewTolerance: 50, closenessMatching: false);

    expect($changed->alignment)->toBe(AlignmentMode::PATIENCE)
        ->and($changed->skewTolerance)->toBe(50)
        ->and($changed->closenessMatching)->toBeFalse()
        ->and($changed->importance)->toBe($settings->importance)
        ->and($settings->skewTolerance)->toBe(2_000);
});

it('takes a skew tolerance from 1 to 30,000 lines', function (int $skew, bool $accepted) {
    $make = fn () => new Settings(skewTolerance: $skew);

    $accepted
        ? expect($make()->skewTolerance)->toBe($skew)
        : expect($make)->toThrow(InvalidArgumentException::class);
})->with([[1, true], [30_000, true], [0, false], [30_001, false], [-5, false]]);

it('has one aligner for each mode', function (AlignmentMode $mode, string $class) {
    expect($mode->aligner())->toBeInstanceOf($class);
})->with([
    [AlignmentMode::STANDARD, Standard::class],
    [AlignmentMode::PATIENCE, Patience::class],
    [AlignmentMode::MYERS, Myers::class],
    [AlignmentMode::UNALIGNED, Unaligned::class],
]);

it('holds the specified numbers', function () {
    expect(get_object_vars(new Tuning))->toBe([
        'anchorAbove' => 500,
        'goodEnough' => 5_000,
        'orphanBlock' => 200,
        'loneLine' => -20,
        'emptyMatch' => -10,
        'neverAligned' => -5_000,
        'unmatched' => -18,
        'farthest' => -40,
        'emptySideNearest' => -11,
        'nearest' => 25,
        'repeatedLimit' => 1_000,
        'sizeLimit' => 5_000,
        'linesAtATime' => 400_000,
    ]);
});
