<?php

use App\Folders\ContentResult;
use App\Folders\FolderRead;
use App\Folders\Listing;
use App\Folders\ReadError;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Status;
use Tests\Fixtures\FolderFixture;
use Tests\Fixtures\MemoryFolders;

function readPaths(array $reads): array
{
    return array_map(fn (FolderRead $read) => $read->left ?? $read->right, $reads);
}

it('asks for both base folders first and pairs them when both have arrived', function () {
    $folders = new MemoryFolders(['a' => '1'], ['a' => '1', 'b' => '1']);
    $tree = $folders->tree();

    [$read] = $tree->nextReads();

    expect([$read->left, $read->right])->toBe(['/left', '/right'])
        ->and($tree->nextReads())->toBe([])
        ->and($tree->root->isBeingRead())->toBeTrue()
        ->and($tree->arrive($read, Side::RIGHT, $folders->listing(Side::RIGHT, '/right')))->toBeFalse()
        ->and($tree->visibleCount())->toBe(0)
        ->and($tree->arrive($read, Side::LEFT, $folders->listing(Side::LEFT, '/left')))->toBeTrue()
        ->and(MemoryFolders::shown($tree))->toBe(['a', 'b'])
        ->and($tree->isReading())->toBeFalse();
});

it('reads folders nearer the top first, and siblings in order', function () {
    $folder = ['b' => ['b1' => ['b2' => []]], 'a' => ['a1' => []], 'c10' => [], 'c9' => []];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();

    while ($reads = $tree->nextReads(1)) {
        $folders->answer($tree, $reads[0]);
    }

    expect($folders->asked)->toBe([
        '/left', '/left/a', '/left/b', '/left/c9', '/left/c10', '/left/a/a1', '/left/b/b1', '/left/b/b1/b2',
    ]);
});

it('keeps no more reads going than it is told to', function () {
    $folder = ['a' => [], 'b' => [], 'c' => []];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();
    $folders->answer($tree, $tree->nextReads()[0]);

    $first = $tree->nextReads(2);

    expect(readPaths($first))->toBe(['/left/a', '/left/b'])
        ->and($tree->nextReads(2))->toBe([]);

    $folders->answer($tree, $first[1]);

    expect(readPaths($tree->nextReads(2)))->toBe(['/left/c']);
});

it('reads a folder the user opens before background work, and opens it when it arrives', function () {
    $folder = ['a' => ['x' => '1'], 'b' => ['x' => '1'], 'c' => ['deep' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();
    $folders->answer($tree, $tree->nextReads()[0]);

    $tree->open($opened = MemoryFolders::row($tree, 'c'));
    $tree->open($opened);

    expect($opened->isOpen)->toBeFalse();

    [$read] = $tree->nextReads(1);

    expect(readPaths([$read]))->toBe(['/left/c']);

    $tree->open($opened);
    $folders->answer($tree, $read);

    expect(MemoryFolders::shown($tree))->toBe(['a', 'b', 'c', '  deep']);

    $folders->finish($tree);

    expect($folders->asked)->toBe(['/left', '/left/c', '/left/a', '/left/b']);
});

it('stays closed when the user closes a folder before it arrives', function () {
    $folder = ['a' => ['x' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();
    $folders->answer($tree, $tree->nextReads()[0]);
    $tree->open(MemoryFolders::row($tree, 'a'));
    $tree->close(MemoryFolders::row($tree, 'a'));

    expect(MemoryFolders::shown($folders->finish($tree)))->toBe(['a']);
});

it('accepts folders in any order of arrival', function () {
    $folder = ['a' => ['x' => '1'], 'b' => ['y' => '1']];
    $folders = new MemoryFolders($folder, ['a' => ['x' => '2'], 'b' => ['y' => '1']]);
    $tree = $folders->tree();
    $folders->answer($tree, $tree->nextReads()[0]);
    [$a, $b] = $tree->nextReads();

    $folders->answer($tree, $b);

    expect($tree->root->statuses())->toBe([Status::UNKNOWN, Status::SAME]);

    $folders->answer($tree, $a);

    expect($tree->root->statuses())->toBe([Status::SAME, Status::DIFFERENT]);
});

it('does not scan a top-level folder that is on one side only, until it is opened', function () {
    $folders = new MemoryFolders(['only' => ['deep' => ['x' => '5']], 'both' => ['alone' => []]], ['both' => []]);
    $tree = $folders->readTree();
    $only = MemoryFolders::row($tree, 'only');

    expect($folders->asked)->toBe(['/left', '/left/both', '/left/both/alone'])
        ->and($only->isRead)->toBeFalse()
        ->and($only->statuses())->toBe([Status::LEFT_ORPHAN])
        ->and($only->size(Side::LEFT))->toBeNull()
        ->and($tree->root->size(Side::LEFT))->toBeNull();

    $tree->open($only);
    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe(['both', 'only', '  deep'])
        ->and(MemoryFolders::row($tree, 'only/deep')->isRead)->toBeFalse();

    $tree->open(MemoryFolders::row($tree, 'only/deep'));
    $folders->finish($tree);

    expect($only->size(Side::LEFT))->toBe(5)
        ->and($only->size(Side::RIGHT))->toBeNull()
        ->and($tree->root->size(Side::LEFT))->toBe(5);
});

it('scans top-level one-sided folders when the setting is on', function () {
    $folders = new MemoryFolders(['only' => ['x' => '5']], []);

    expect($folders->readTree(new Settings(scanTopLevelOrphans: true))->root->size(Side::LEFT))->toBe(5);
});

it('reads only what is opened when background scanning is off', function () {
    $folder = ['a' => ['x' => '1'], 'b' => []];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree(new Settings(scanInBackground: false));

    expect($folders->asked)->toBe(['/left'])
        ->and(MemoryFolders::row($tree, 'a')->statuses())->toBe([Status::UNKNOWN]);
});

it('marks a folder that cannot be opened and carries on with the rest', function () {
    $folders = new MemoryFolders(
        ['locked' => ReadError::NOT_READABLE, 'open' => ['x' => '1']],
        ['locked' => ['secret' => '1'], 'open' => ['x' => '1']],
    );
    $tree = $folders->readTree();
    $locked = MemoryFolders::row($tree, 'locked');

    expect($locked->error(Side::LEFT))->toBe(ReadError::NOT_READABLE)
        ->and($locked->error(Side::RIGHT))->toBeNull()
        ->and($locked->statuses())->toBe([Status::UNKNOWN])
        ->and($locked->children)->toBe([])
        ->and($locked->size(Side::RIGHT))->toBeNull()
        ->and(MemoryFolders::row($tree, 'open')->statuses())->toBe([Status::SAME])
        ->and($tree->isReading())->toBeFalse();
});

it('does not enter a followed link that leads back, and compares the rest', function () {
    $left = new FolderFixture;
    $right = new FolderFixture;

    try {
        foreach ([$left, $right] as $side) {
            $side->file('a/x.txt', 3, 1_700_000_000);
            $side->link('a/loop', '../a');
        }

        $settings = new Settings(followLinks: true);
        $tree = new App\Folders\Tree($left->path, $right->path, $settings);

        while ($reads = $tree->nextReads()) {
            foreach ($reads as $read) {
                $tree->arrive($read, Side::LEFT, Listing::read($read->left, $settings));
                $tree->arrive($read, Side::RIGHT, Listing::read($read->right, $settings));
            }
        }

        expect(MemoryFolders::row($tree, 'a/loop')->error(Side::LEFT))->toBe(ReadError::LEADS_BACK)
            ->and(MemoryFolders::row($tree, 'a/x.txt')->status)->toBe(Status::SAME)
            ->and($tree->path(MemoryFolders::row($tree, 'a/x.txt'), Side::RIGHT))->toBe($right->at('a/x.txt'));
    } finally {
        $left->remove();
        $right->remove();
    }
});

it('stops all reading and keeps the rows that are there', function () {
    $folder = ['a' => ['x' => '1'], 'b' => ['y' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree();
    $folders->answer($tree, $tree->nextReads()[0]);
    [$late] = $tree->nextReads(1);

    $tree->stop();
    $folders->answer($tree, $late);

    expect($tree->isReading())->toBeFalse()
        ->and($tree->nextReads())->toBe([])
        ->and(MemoryFolders::shown($tree))->toBe(['a', 'b'])
        ->and(MemoryFolders::row($tree, 'a')->isBeingRead())->toBeFalse()
        ->and(MemoryFolders::row($tree, 'a')->isRead)->toBeFalse();

    $tree->open(MemoryFolders::row($tree, 'a'));
    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe(['a', '  x', 'b'])
        ->and(MemoryFolders::row($tree, 'b')->isRead)->toBeFalse();
});

it('shows the base folders’ rows when a comparison stopped at the start is refreshed', function () {
    $folders = new MemoryFolders(['a' => '1'], ['a' => '1']);
    $tree = $folders->tree();
    $tree->nextReads();
    $tree->stop();

    expect($tree->visibleCount())->toBe(0);

    $tree->refresh();
    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe(['a']);
});

it('reads everything beneath the rows it is asked to read',function () {
    $folder = ['a' => ['deep' => ['x' => '1']], 'b' => ['y' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree(new Settings(scanInBackground: false));

    $tree->read([MemoryFolders::row($tree, 'a')]);
    $folders->finish($tree);

    expect(MemoryFolders::row($tree, 'a/deep/x')->status)->toBe(Status::SAME)
        ->and(MemoryFolders::row($tree, 'b')->isRead)->toBeFalse()
        ->and(MemoryFolders::shown($tree))->toBe(['a', 'b']);
});

it('does not read a folder that is no longer in the tree', function () {
    $folders = new MemoryFolders(['a' => []], ['a' => []]);
    $tree = $folders->readTree();
    $gone = MemoryFolders::row($tree, 'a');
    $folders->left = $folders->right = [];
    $tree->refresh();
    $folders->finish($tree);

    $tree->refresh([$gone]);
    $tree->read([$gone]);

    expect($tree->isReading())->toBeFalse();
});

it('ignores a result for a row that is no longer in the tree', function () {
    $folders = new MemoryFolders(['a' => '1'], ['a' => '1']);
    $tree = $folders->readTree();
    $gone = MemoryFolders::row($tree, 'a');
    $folders->left = $folders->right = [];
    $tree->refresh();
    $folders->finish($tree);

    expect($tree->record($gone, ContentResult::BINARY_SAME))->toBeFalse()
        ->and($tree->row($gone->id))->toBeNull();
});
