<?php

use App\Folders\ContentResult;
use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Pair;
use App\Folders\QuickTests;
use App\Folders\Settings;
use App\Folders\Status;

function statusOf(
    string $sizes,
    string $times,
    ContentResult $content = ContentResult::NOT_COMPARED,
    Settings $settings = new Settings,
    string $rightName = 'a',
): Status {
    $time = ['equal' => 1000, 'left later' => 2000, 'right later' => 0][$times];

    return Status::ofPair(
        new Pair(
            new Entry('a', EntryKind::FILE, $sizes === 'equal' ? 10 : 20, $time),
            new Entry($rightName, EntryKind::FILE, 10, 1000),
        ),
        $content,
        new QuickTests($settings),
    );
}

function linkStatus(string $target, int $time, Settings $settings = new Settings, string $rightName = 'a'): Status
{
    return Status::ofPair(
        new Pair(
            new Entry('a', EntryKind::LINK, 1, $time, $target),
            new Entry($rightName, EntryKind::LINK, 1, 1000, 'x'),
        ),
        ContentResult::NOT_COMPARED,
        new QuickTests($settings),
    );
}

it('follows the table of consequences', function (string $sizes, string $times, ContentResult $content, bool $override, Status $status) {
    expect(statusOf($sizes, $times, $content, new Settings(overrideQuickTests: $override)))->toBe($status);
})->with([
    ['equal', 'equal', ContentResult::NOT_COMPARED, true, Status::SAME],
    ['differs', 'equal', ContentResult::NOT_COMPARED, true, Status::DIFFERENT],
    ['differs', 'left later', ContentResult::NOT_COMPARED, true, Status::LEFT_NEWER],
    ['equal', 'left later', ContentResult::BINARY_SAME, true, Status::SAME],
    ['equal', 'left later', ContentResult::BINARY_SAME, false, Status::LEFT_NEWER],
    ['equal', 'equal', ContentResult::BINARY_DIFFERENT, true, Status::DIFFERENT],
    ['equal', 'left later', ContentResult::BINARY_DIFFERENT, true, Status::LEFT_NEWER],
]);

it('follows the table of how results change the rows', function (string $sizes, string $times, ContentResult $content, bool $ignored, Status $status) {
    expect(statusOf($sizes, $times, $content, new Settings(ignoreUnimportant: $ignored)))->toBe($status);
})->with([
    ['equal', 'equal', ContentResult::RULES_SAME, false, Status::SAME],
    ['equal', 'equal', ContentResult::IMPORTANT_DIFFERENCES, false, Status::DIFFERENT],
    ['equal', 'right later', ContentResult::IMPORTANT_DIFFERENCES, false, Status::RIGHT_NEWER],
    ['differs', 'equal', ContentResult::BINARY_DIFFERENT, false, Status::DIFFERENT],
    ['differs', 'equal', ContentResult::RULES_SAME, false, Status::SAME],
    ['differs', 'equal', ContentResult::UNIMPORTANT_DIFFERENCES, false, Status::DIFFERENT],
    ['differs', 'equal', ContentResult::UNIMPORTANT_DIFFERENCES, true, Status::SAME],
]);

it('leaves the quick test status alone when the contents could not be compared', function () {
    expect(statusOf('equal', 'equal', ContentResult::NOT_COMPARABLE))->toBe(Status::SAME)
        ->and(statusOf('differs', 'equal', ContentResult::NOT_COMPARABLE))->toBe(Status::DIFFERENT)
        ->and(statusOf('equal', 'left later', ContentResult::NOT_COMPARABLE))->toBe(Status::LEFT_NEWER);
});

it('keeps the size difference when a match may not override it', function () {
    expect(statusOf('differs', 'equal', ContentResult::BINARY_SAME, new Settings(overrideQuickTests: false)))
        ->toBe(Status::DIFFERENT);
});

it('calls a pair different for its name case when that is compared', function () {
    expect(statusOf('equal', 'equal', settings: new Settings(compareNameCase: true), rightName: 'A'))->toBe(Status::DIFFERENT)
        ->and(statusOf('equal', 'equal', rightName: 'A'))->toBe(Status::SAME);
});

it('calls an entry on one side an orphan', function () {
    $entry = new Entry('a', EntryKind::FILE, 1, 1);
    $quick = new QuickTests(new Settings);

    expect(Status::ofPair(new Pair($entry, null), ContentResult::NOT_COMPARED, $quick))->toBe(Status::LEFT_ORPHAN)
        ->and(Status::ofPair(new Pair(null, $entry), ContentResult::NOT_COMPARED, $quick))->toBe(Status::RIGHT_ORPHAN);
});

it('compares links by their targets, and their times exactly', function () {
    expect(linkStatus('x', 5000))->toBe(Status::SAME)
        ->and(linkStatus('x', 1000, new Settings(compareNameCase: true), 'A'))->toBe(Status::DIFFERENT)
        ->and(linkStatus('y', 1000))->toBe(Status::DIFFERENT)
        ->and(linkStatus('y', 1001))->toBe(Status::LEFT_NEWER)
        ->and(linkStatus('y', 999))->toBe(Status::RIGHT_NEWER)
        ->and(linkStatus('y', 1001, new Settings(compareTimes: false)))->toBe(Status::DIFFERENT);
});
