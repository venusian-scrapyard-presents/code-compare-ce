<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\FolderDisplay;
use App\Folders\NameFilter;
use App\Folders\Settings as FolderRules;
use App\Folders\Side;
use App\Folders\SortColumn;
use App\Folders\SortOrder;
use App\Sessions\Columns;
use App\Sessions\FolderSettings;
use App\Sessions\SettingsCodec;
use App\Sessions\TextFilter;
use App\Sessions\TextSettings;
use App\Text\Alignment\AlignmentMode;
use App\Text\Importance;
use App\Text\Settings as TextRules;

/** Through JSON and back, as a database keeps it. */
function throughStorage(object $settings): object
{
    $json = json_encode(SettingsCodec::write($settings), JSON_THROW_ON_ERROR);

    return SettingsCodec::read($settings::class, json_decode($json, true, flags: JSON_THROW_ON_ERROR));
}

it('keeps every setting of a folder comparison', function () {
    // Each switch the other way round, so that one left out would come back as its default.
    $rules = array_map(fn (bool|int $value) => is_bool($value) ? ! $value : $value + 5, get_object_vars(new FolderRules));
    $settings = new FolderSettings(
        new FolderRules(...$rules),
        new Filters(DisplayFilter::DIFFERENCES, NameFilter::parse('*.php;-*.log;src/;-vendor/'), FolderDisplay::FILES),
        new SortOrder(SortColumn::MODIFIED, Side::RIGHT, true),
        new Columns(size: false, sizeWidth: 80, modifiedWidth: 140),
    );

    expect(throughStorage($settings))->toEqual($settings);
});

it('keeps every setting of a text comparison', function () {
    $settings = new TextSettings(
        new TextRules(
            new Importance(true, true, true, false, false),
            true, true, true, AlignmentMode::PATIENCE, 50, false, true,
        ),
        TextFilter::SAME,
    );

    expect(throughStorage($settings))->toEqual($settings);
});

it('keeps the defaults, and a name filter that was emptied', function () {
    $emptied = new FolderSettings(filters: new Filters(names: NameFilter::parse('')));

    expect(throughStorage(new FolderSettings))->toEqual(new FolderSettings)
        ->and((string) throughStorage($emptied)->filters->names)->toBe('');
});

it('takes the default for a setting that is missing, unknown or not usable', function (array $stored) {
    expect(SettingsCodec::read(FolderSettings::class, $stored))->toEqual(new FolderSettings);
})->with([
    'nothing stored' => [[]],
    'a setting of another version' => [['theme' => 'dark']],
    'a value of another type' => [['comparison' => ['timeTolerance' => 'two', 'compareSizes' => 1], 'filters' => 'all']],
    'a value that no longer exists' => [['filters' => ['display' => 'CONFLICTS'], 'sort' => ['column' => null]]],
    'a value out of range' => [['comparison' => ['timeTolerance' => -1]]],
]);

it('keeps the settings around one that is not usable', function () {
    $settings = SettingsCodec::read(FolderSettings::class, [
        'comparison' => ['timeTolerance' => 9, 'compareTimes' => 'no'],
    ]);

    expect($settings->comparison)->toEqual(new FolderRules(timeTolerance: 9));
});
