<?php

use App\Folders\ContentResult;
use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Selection;
use App\Folders\Status;
use Tests\Fixtures\MemoryFolders;

it('counts, finds and filters files in folders within folders', function () {
    $files = [];

    foreach (range(1, 4) as $number) {
        $files["file{$number}.php"] = '100';
    }

    $folder = [];

    foreach (range(1, 2) as $outer) {
        foreach (range(1, 3) as $inner) {
            $folder["group{$outer}"]["package{$inner}"] = $files;
        }
    }

    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree();
    $tree->openAll();

    expect($tree->visibleCount())->toBe(2 + 2 * 3 + 2 * 3 * 4)
        ->and($tree->root->count(Status::SAME))->toBe(24)
        ->and($tree->visible(20, 6))->toHaveCount(6);

    $file = MemoryFolders::row($tree, 'group2/package3/file4.php');
    $tree->record($file, ContentResult::BINARY_DIFFERENT);

    expect($tree->root->count(Status::DIFFERENT))->toBe(1)
        ->and($tree->root->count(Status::SAME))->toBe(23)
        ->and($tree->positionOf($file))->toBe($tree->visibleCount() - 1);

    $selection = new Selection($tree);
    $selection->selectAll();

    expect($selection->pairs())->toHaveCount(24);

    foreach ($selection->pairs() as $row) {
        $tree->record($row, ContentResult::BINARY_SAME);
    }

    $tree->record($file, ContentResult::BINARY_DIFFERENT);
    $tree->applyFilters(new Filters(DisplayFilter::DIFFERENCES));

    expect(MemoryFolders::shown($tree))->toBe(['group2', '  package3', '    file4.php']);
});
