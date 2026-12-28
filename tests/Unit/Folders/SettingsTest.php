<?php

use App\Folders\Settings;

it('starts with the specified defaults', function () {
    expect(get_object_vars(new Settings))->toBe([
        'compareSizes' => true,
        'compareTimes' => true,
        'timeTolerance' => 2,
        'ignoreDaylightSaving' => false,
        'ignoreTimezones' => false,
        'compareNameCase' => false,
        'ignoreExtensions' => false,
        'overrideQuickTests' => true,
        'ignoreUnimportant' => false,
        'scanInBackground' => true,
        'scanTopLevelOrphans' => false,
        'followLinks' => false,
    ]);
});

it('gives a copy with some settings changed', function () {
    $settings = new Settings(timeTolerance: 5);
    $changed = $settings->with(ignoreUnimportant: true);

    expect($changed->ignoreUnimportant)->toBeTrue()
        ->and($changed->timeTolerance)->toBe(5)
        ->and($settings->ignoreUnimportant)->toBeFalse();
});

it('refuses a tolerance outside its range', function (int $tolerance) {
    new Settings(timeTolerance: $tolerance);
})->with([-1, 32768])->throws(InvalidArgumentException::class);

it('accepts both ends of the tolerance range', function () {
    expect((new Settings(timeTolerance: 0))->timeTolerance)->toBe(0)
        ->and((new Settings(timeTolerance: 32767))->timeTolerance)->toBe(32767);
});
