<?php

use App\Folders\ContentResult;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Status;
use Tests\Fixtures\MemoryFolders;

it('starts closed and opens one folder at a time', function () {
    $folder = ['src' => ['lib' => ['z' => '1'], 'a' => '1'], 'b' => '1'];
    $tree = (new MemoryFolders($folder, $folder))->readTree();

    expect(MemoryFolders::shown($tree))->toBe(['src', 'b']);

    $tree->toggle(MemoryFolders::row($tree, 'src'));

    expect(MemoryFolders::shown($tree))->toBe(['src', '  lib', '  a', 'b']);

    $tree->toggle(MemoryFolders::row($tree, 'src'));

    expect(MemoryFolders::shown($tree))->toBe(['src', 'b']);
});

it('remembers what was open inside a folder that is closed', function () {
    $folder = ['a' => ['b' => ['c' => '1']]];
    $tree = (new MemoryFolders($folder, $folder))->readTree();
    $tree->open(MemoryFolders::row($tree, 'a/b'));

    expect(MemoryFolders::shown($tree))->toBe(['a']);

    $tree->open(MemoryFolders::row($tree, 'a'));

    expect(MemoryFolders::shown($tree))->toBe(['a', '  b', '    c']);
});

it('opens and closes everything beneath a folder', function () {
    $folder = ['a' => ['b' => ['c' => '1']], 'd' => ['e' => '1']];
    $tree = (new MemoryFolders($folder, $folder))->readTree();

    $tree->openBeneath(MemoryFolders::row($tree, 'a'));

    expect(MemoryFolders::shown($tree))->toBe(['a', '  b', '    c', 'd']);

    $tree->closeBeneath(MemoryFolders::row($tree, 'a'));
    $tree->open(MemoryFolders::row($tree, 'a'));

    expect(MemoryFolders::shown($tree))->toBe(['a', '  b', 'd']);
});

it('opens and closes the whole tree, reading what has not been read', function () {
    $folders = new MemoryFolders(['a' => ['b' => ['c' => '1']], 'only' => ['x' => ['y' => '1']]], ['a' => ['b' => []]]);
    $tree = $folders->tree(new Settings(scanInBackground: false));
    $folders->finish($tree);

    $tree->openAll();
    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe(['a', '  b', '    c', 'only', '  x', '    y']);

    $tree->closeAll();

    expect(MemoryFolders::shown($tree))->toBe(['a', 'only'])
        ->and(MemoryFolders::row($tree, 'a/b')->isOpen)->toBeFalse();
});

it('answers any range of visible rows and the position of a row', function () {
    $folder = ['a' => ['x' => '1', 'y' => '1'], 'b' => '1'];
    $tree = (new MemoryFolders($folder, $folder))->readTree();
    $tree->openAll();

    expect(array_map(fn ($row) => $row->name(), $tree->visible(1, 2)))->toBe(['x', 'y'])
        ->and($tree->visible(3, 50))->toHaveCount(1)
        ->and($tree->visible(4, 5))->toBe([])
        ->and($tree->visible(-2, 3))->toHaveCount(1)
        ->and($tree->positionOf(MemoryFolders::row($tree, 'b')))->toBe(3);

    $tree->closeAll();

    expect($tree->positionOf(MemoryFolders::row($tree, 'a/x')))->toBeNull();
});

it('gives a folder the set of every status beneath it', function () {
    $tree = (new MemoryFolders(
        ['src' => ['deep' => ['newer' => '1@90', 'same' => '1'], 'only' => '1'], 'plain' => ['x' => '1']],
        ['src' => ['deep' => ['newer' => '1@10', 'same' => '1']], 'plain' => ['x' => '1']],
    ))->readTree();

    expect(MemoryFolders::row($tree, 'src')->statuses())->toBe([Status::SAME, Status::LEFT_NEWER, Status::LEFT_ORPHAN])
        ->and(MemoryFolders::row($tree, 'src')->count(Status::SAME))->toBe(1)
        ->and(MemoryFolders::row($tree, 'plain')->statuses())->toBe([Status::SAME])
        ->and($tree->root->count(Status::SAME))->toBe(2);
});

it('calls an empty folder on both sides same, and one on a single side an orphan', function () {
    $tree = (new MemoryFolders(
        ['empty' => [], 'holder' => ['alone' => []]],
        ['empty' => [], 'holder' => []],
    ))->readTree();

    expect(MemoryFolders::row($tree, 'empty')->statuses())->toBe([Status::SAME])
        ->and(MemoryFolders::row($tree, 'holder/alone')->statuses())->toBe([Status::LEFT_ORPHAN])
        ->and(MemoryFolders::row($tree, 'holder')->statuses())->toBe([Status::LEFT_ORPHAN]);
});

it('never compares the time of a folder', function () {
    $folders = new MemoryFolders(['a' => []], ['a' => []]);
    $tree = $folders->tree();
    [$read] = $tree->nextReads();
    $tree->arrive($read, Side::LEFT, $folders->listing(Side::LEFT, '/left'));
    $tree->arrive($read, Side::RIGHT, new App\Folders\Listing('/right', [
        new App\Folders\Entry('a', App\Folders\EntryKind::FOLDER, modified: 999_999),
    ]));
    $folders->finish($tree);

    expect(MemoryFolders::row($tree, 'a')->statuses())->toBe([Status::SAME]);
});

it('updates every ancestor when a content result changes a file', function () {
    $folder = ['a' => ['b' => ['x' => '1', 'y' => '1']]];
    $tree = (new MemoryFolders($folder, $folder))->readTree();
    $file = MemoryFolders::row($tree, 'a/b/x');

    expect($tree->record($file, ContentResult::BINARY_DIFFERENT))->toBeTrue()
        ->and($file->contentResult)->toBe(ContentResult::BINARY_DIFFERENT)
        ->and($file->status)->toBe(Status::DIFFERENT);

    foreach (['a/b', 'a'] as $path) {
        expect(MemoryFolders::row($tree, $path)->statuses())->toBe([Status::SAME, Status::DIFFERENT]);
    }

    $tree->record($file, ContentResult::BINARY_SAME);

    expect($tree->root->statuses())->toBe([Status::SAME])
        ->and($tree->root->count(Status::SAME))->toBe(2);
});

it('takes no content result for a row without a file on both sides', function () {
    $tree = (new MemoryFolders(
        ['only' => '1', 'link' => '->x', 'folder' => []],
        ['link' => '->x', 'folder' => []],
    ))->readTree();

    foreach (['only', 'link', 'folder'] as $name) {
        expect($tree->record(MemoryFolders::row($tree, $name), ContentResult::BINARY_SAME))->toBeFalse();
    }
});

it('evaluates every row again from stored results when a rule changes', function () {
    $tree = (new MemoryFolders(['a' => ['x' => '1']], ['a' => ['x' => '2']]))->readTree();
    $file = MemoryFolders::row($tree, 'a/x');
    $tree->record($file, ContentResult::UNIMPORTANT_DIFFERENCES);

    expect($file->status)->toBe(Status::DIFFERENT);

    $tree->applySettings($tree->settings->with(ignoreUnimportant: true));

    expect($file->status)->toBe(Status::SAME)
        ->and($file->contentResult)->toBe(ContentResult::UNIMPORTANT_DIFFERENCES)
        ->and($tree->root->statuses())->toBe([Status::SAME]);
});

it('refuses to change a setting that decides what is read or paired', function () {
    (new MemoryFolders([], []))->readTree()->applySettings(new Settings(followLinks: true));
})->throws(InvalidArgumentException::class);

it('adds up the sizes beneath a folder for each side', function () {
    $tree = (new MemoryFolders(
        ['a' => ['b' => ['x' => '10'], 'y' => '5']],
        ['a' => ['b' => ['x' => '7']]],
    ))->readTree();
    $row = MemoryFolders::row($tree, 'a');

    expect($row->size(Side::LEFT))->toBe(15)
        ->and($row->size(Side::RIGHT))->toBe(7);
});
