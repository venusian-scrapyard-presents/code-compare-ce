<?php

use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Pair;
use App\Folders\PairedBy;
use App\Folders\QuickTests;
use App\Folders\Settings;
use App\Folders\Side;

function filePair(
    int $leftSize = 1,
    int $rightSize = 1,
    int|float|null $leftTime = 0,
    int|float|null $rightTime = 0,
    string $leftName = 'a',
    string $rightName = 'a',
    PairedBy $by = PairedBy::NAME,
): Pair {
    return new Pair(
        new Entry($leftName, EntryKind::FILE, $leftSize, $leftTime),
        new Entry($rightName, EntryKind::FILE, $rightSize, $rightTime),
        $by,
    );
}

it('follows the modification time table', function (int $difference, bool $equal, bool $equalDst, bool $equalZone) {
    $tests = [
        [new Settings, $equal],
        [new Settings(ignoreDaylightSaving: true), $equalDst],
        [new Settings(ignoreTimezones: true), $equalZone],
    ];

    foreach ($tests as [$settings, $expected]) {
        $quick = new QuickTests($settings);

        expect($quick->newerSide(filePair(leftTime: 500_000 + $difference, rightTime: 500_000)))
            ->toBe($expected ? null : Side::LEFT)
            ->and($quick->newerSide(filePair(leftTime: 500_000, rightTime: 500_000 + $difference)))
            ->toBe($expected ? null : Side::RIGHT);
    }
})->with([
    '2 s' => [2, true, true, true],
    '3 s' => [3, false, false, false],
    '3597 s' => [3597, false, false, false],
    '3598 s' => [3598, false, true, true],
    '3600 s' => [3600, false, true, true],
    '3602 s' => [3602, false, true, true],
    '3603 s' => [3603, false, false, false],
    '7199 s' => [7199, false, false, true],
    '86398 s' => [86398, false, false, true],
    '86400 s' => [86400, false, false, false],
]);

it('drops fractions of a second before subtracting', function () {
    $quick = new QuickTests(new Settings);

    expect($quick->newerSide(filePair(leftTime: 12.9, rightTime: 10.1)))->toBeNull()
        ->and($quick->newerSide(filePair(leftTime: 13.1, rightTime: 10.9)))->toBe(Side::LEFT);
});

it('takes a missing time as equal', function () {
    $quick = new QuickTests(new Settings);

    expect($quick->newerSide(filePair(leftTime: null, rightTime: 900)))->toBeNull()
        ->and($quick->newerSide(filePair(leftTime: 900, rightTime: null)))->toBeNull();
});

it('honours the tolerance and the switch for times', function () {
    $pair = filePair(leftTime: 10);

    expect((new QuickTests(new Settings(timeTolerance: 10)))->newerSide($pair))->toBeNull()
        ->and((new QuickTests(new Settings(timeTolerance: 0)))->newerSide(filePair(leftTime: 1)))->toBe(Side::LEFT)
        ->and((new QuickTests(new Settings(compareTimes: false)))->newerSide($pair))->toBeNull();
});

it('compares sizes by byte count, when sizes are compared', function () {
    expect((new QuickTests(new Settings))->sizesDiffer(filePair(1, 2)))->toBeTrue()
        ->and((new QuickTests(new Settings))->sizesDiffer(filePair(2, 2)))->toBeFalse()
        ->and((new QuickTests(new Settings(compareSizes: false)))->sizesDiffer(filePair(1, 2)))->toBeFalse();
});

it('compares name case only when asked to, and not for names paired without their extension', function () {
    $case = new QuickTests(new Settings(compareNameCase: true));

    expect((new QuickTests(new Settings))->namesDiffer(filePair(leftName: 'a', rightName: 'A')))->toBeFalse()
        ->and($case->namesDiffer(filePair(leftName: 'a', rightName: 'A')))->toBeTrue()
        ->and($case->namesDiffer(filePair(leftName: 'a', rightName: 'a')))->toBeFalse()
        ->and($case->namesDiffer(filePair(leftName: 'a.x', rightName: 'A.y', by: PairedBy::NAME_WITHOUT_EXTENSION)))->toBeFalse();
});
