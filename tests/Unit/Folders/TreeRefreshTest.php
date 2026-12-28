<?php

use App\Folders\ContentResult;
use App\Folders\ReadError;
use App\Folders\Side;
use App\Folders\Status;
use Tests\Fixtures\MemoryFolders;

it('keeps the row and result of an unchanged pair, and drops the result of a changed one', function () {
    $folder = ['same' => '1', 'changed' => '1', 'gone' => '1'];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree();
    $same = MemoryFolders::row($tree, 'same');
    $changed = MemoryFolders::row($tree, 'changed');
    $tree->record($same, ContentResult::BINARY_DIFFERENT);
    $tree->record($changed, ContentResult::BINARY_DIFFERENT);

    $folders->left = ['same' => '1', 'changed' => '1@1001', 'new' => '1'];
    $folders->right = ['same' => '1', 'changed' => '1'];
    $tree->refresh();
    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe(['changed', 'new', 'same'])
        ->and(MemoryFolders::row($tree, 'same'))->toBe($same)
        ->and($same->contentResult)->toBe(ContentResult::BINARY_DIFFERENT)
        ->and($same->status)->toBe(Status::DIFFERENT)
        ->and(MemoryFolders::row($tree, 'changed'))->toBe($changed)
        ->and($changed->contentResult)->toBe(ContentResult::NOT_COMPARED)
        ->and($changed->status)->toBe(Status::SAME)
        ->and($tree->root->statuses())->toBe([Status::SAME, Status::DIFFERENT, Status::LEFT_ORPHAN]);
});

it('re-reads every folder that was read, open or closed, and leaves the rows in place meanwhile', function () {
    $folder = ['open' => ['inner' => ['x' => '1']], 'closed' => ['y' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree();
    $tree->open(MemoryFolders::row($tree, 'open'));
    $folders->asked = [];

    $tree->refresh();

    expect(MemoryFolders::shown($tree))->toBe(['closed', 'open', '  inner']);

    $folders->finish($tree);

    expect($folders->asked)->toBe(['/left', '/left/closed', '/left/open', '/left/open/inner'])
        ->and(MemoryFolders::shown($tree))->toBe(['closed', 'open', '  inner']);
});

it('re-reads only the selected rows', function () {
    $folder = ['a' => ['x' => '1', 'deep' => ['y' => '1']], 'b' => ['z' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree();
    $folders->asked = [];

    $tree->refresh([MemoryFolders::row($tree, 'b/z')]);
    $folders->finish($tree);

    expect($folders->asked)->toBe(['/left/b']);

    $folders->asked = [];
    $tree->refresh([MemoryFolders::row($tree, 'a')]);
    $folders->finish($tree);

    expect($folders->asked)->toBe(['/left/a', '/left/a/deep']);
});

it('drops the result when a pair changes partner, and keeps the row', function () {
    $folders = new MemoryFolders(['a' => '1'], []);
    $tree = $folders->readTree();
    $row = MemoryFolders::row($tree, 'a');
    $folders->right = ['a' => '1'];
    $tree->refresh();
    $folders->finish($tree);

    expect(MemoryFolders::row($tree, 'a'))->toBe($row)
        ->and($row->status)->toBe(Status::SAME);

    $tree->record($row, ContentResult::BINARY_DIFFERENT);
    $folders->right = [];
    $tree->refresh();
    $folders->finish($tree);

    expect($row->status)->toBe(Status::LEFT_ORPHAN)
        ->and($row->contentResult)->toBe(ContentResult::NOT_COMPARED);
});

it('reads a folder again, and opens it again, when it appears on the other side', function () {
    $folders = new MemoryFolders(['a' => ['x' => '1']], []);
    $tree = $folders->readTree();
    $tree->open(MemoryFolders::row($tree, 'a'));
    $folders->finish($tree);

    expect($tree->root->statuses())->toBe([Status::LEFT_ORPHAN]);

    $folders->right = ['a' => ['x' => '1']];
    $tree->refresh();
    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe(['a', '  x'])
        ->and($tree->root->statuses())->toBe([Status::SAME]);
});

it('starts a new row when a file becomes a folder', function () {
    $folders = new MemoryFolders(['a' => '1'], ['a' => '1']);
    $tree = $folders->readTree();
    $row = MemoryFolders::row($tree, 'a');
    $folders->left = $folders->right = ['a' => ['x' => '1']];
    $tree->refresh();
    $folders->finish($tree);

    expect(MemoryFolders::row($tree, 'a'))->not->toBe($row)
        ->and(MemoryFolders::row($tree, 'a/x')->status)->toBe(Status::SAME);
});

it('shows the error of a folder that has gone, and recovers when it is back', function () {
    $folder = ['a' => ['x' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree();
    $row = MemoryFolders::row($tree, 'a');

    $folders->right = ['a' => ReadError::NOT_FOUND];
    $tree->refresh([$row]);
    $folders->finish($tree);

    expect($row->error(Side::RIGHT))->toBe(ReadError::NOT_FOUND)
        ->and($tree->root->statuses())->toBe([Status::UNKNOWN]);

    $folders->right = $folder;
    $tree->refresh([$row]);
    $folders->finish($tree);

    expect($row->error(Side::RIGHT))->toBeNull()
        ->and($tree->root->statuses())->toBe([Status::SAME]);
});

it('discards a result worked out from files that have since changed', function () {
    $folders = new MemoryFolders(['a' => '1'], ['a' => '1']);
    $tree = $folders->readTree();
    $row = MemoryFolders::row($tree, 'a');
    $compared = $row->pair;

    $tree->refresh();
    $folders->finish($tree);

    expect($tree->record($row, ContentResult::BINARY_SAME, $compared))->toBeTrue();

    $folders->left = ['a' => '1@1002'];
    $tree->refresh();
    $folders->finish($tree);

    expect($tree->record($row, ContentResult::BINARY_SAME, $compared))->toBeFalse()
        ->and($row->contentResult)->toBe(ContentResult::NOT_COMPARED);
});
