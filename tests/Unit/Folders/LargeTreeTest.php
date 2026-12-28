<?php

use App\Folders\ContentResult;
use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Selection;
use App\Folders\Status;
use Tests\Fixtures\MemoryFolders;

it('handles a tree of fifty thousand rows', function () {
    $files = [];

    foreach (range(1, 99) as $number) {
        $files["file{$number}.php"] = '100';
    }

    $folder = [];

    foreach (range(1, 20) as $outer) {
        foreach (range(1, 25) as $inner) {
            $folder["group{$outer}"]["package{$inner}"] = $files;
        }
    }

    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree();
    $tree->openAll();

    expect($tree->visibleCount())->toBe(20 + 20 * 25 + 20 * 25 * 99)
        ->and($tree->root->count(Status::SAME))->toBe(49_500)
        ->and($tree->visible(40_000, 60))->toHaveCount(60);

    $file = MemoryFolders::row($tree, 'group20/package25/file99.php');
    $tree->record($file, ContentResult::BINARY_DIFFERENT);

    expect($tree->root->count(Status::DIFFERENT))->toBe(1)
        ->and($tree->root->count(Status::SAME))->toBe(49_499)
        ->and($tree->positionOf($file))->toBe($tree->visibleCount() - 1);

    $selection = new Selection($tree);
    $selection->selectAll();

    expect($selection->pairs())->toHaveCount(49_500);

    foreach ($selection->pairs() as $row) {
        $tree->record($row, ContentResult::BINARY_SAME);
    }

    $tree->record($file, ContentResult::BINARY_DIFFERENT);
    $tree->applyFilters(new Filters(DisplayFilter::DIFFERENCES));

    expect(MemoryFolders::shown($tree))->toBe(['group20', '  package25', '    file99.php']);
});
