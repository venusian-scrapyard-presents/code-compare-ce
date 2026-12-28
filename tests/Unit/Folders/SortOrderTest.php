<?php

use App\Folders\Side;
use App\Folders\SortColumn;
use App\Folders\SortOrder;
use Tests\Fixtures\MemoryFolders;

function sortedNames(array $left, array $right, SortOrder $order): array
{
    $tree = (new MemoryFolders($left, $right))->readTree();
    $tree->sort($order);

    return MemoryFolders::shown($tree);
}

it('sorts by name ascending, numbers by value, folders first', function () {
    $folder = ['file10' => '1', 'file2' => '1', 'File1' => '1', 'zebra' => [], 'Apple' => []];

    expect(sortedNames($folder, $folder, new SortOrder))->toBe(['Apple', 'zebra', 'File1', 'file2', 'file10']);
});

it('keeps folders first when the order is reversed', function () {
    $folder = ['a' => '1', 'b' => '1', 'x' => [], 'y' => []];

    expect(sortedNames($folder, $folder, new SortOrder(descending: true)))->toBe(['y', 'x', 'b', 'a']);
});

it('sorts by the size of the chosen side, with rows missing there last', function () {
    $left = ['a' => '30', 'b' => '10', 'c' => '20', 'only-left' => '1'];
    $right = ['a' => '1', 'b' => '3', 'c' => '2', 'only-right' => '9'];

    expect(sortedNames($left, $right, new SortOrder(SortColumn::SIZE, Side::LEFT)))
        ->toBe(['only-left', 'b', 'c', 'a', 'only-right'])
        ->and(sortedNames($left, $right, new SortOrder(SortColumn::SIZE, Side::RIGHT)))
        ->toBe(['a', 'c', 'b', 'only-right', 'only-left'])
        ->and(sortedNames($left, $right, new SortOrder(SortColumn::SIZE, Side::LEFT, true)))
        ->toBe(['a', 'c', 'b', 'only-left', 'only-right']);
});

it('sorts by time, with names deciding between equal times', function () {
    $folder = ['c' => '1@50', 'b' => '1@20', 'a' => '1@50', 'd' => '1@10'];

    expect(sortedNames($folder, $folder, new SortOrder(SortColumn::MODIFIED)))->toBe(['d', 'b', 'a', 'c'])
        ->and(sortedNames($folder, $folder, new SortOrder(SortColumn::MODIFIED, descending: true)))->toBe(['a', 'c', 'b', 'd']);
});

it('sorts within each folder', function () {
    $folder = ['src' => ['b' => '1', 'a' => '2'], 'z' => '1'];
    $tree = (new MemoryFolders($folder, $folder))->readTree();
    $tree->openAll();
    $tree->sort(new SortOrder(descending: true));

    expect(MemoryFolders::shown($tree))->toBe(['src', '  b', '  a', 'z']);
});

it('reverses when the same header is clicked again', function () {
    $order = (new SortOrder)->clicked(SortColumn::SIZE, Side::LEFT);

    expect($order)->toEqual(new SortOrder(SortColumn::SIZE, Side::LEFT))
        ->and($order->clicked(SortColumn::SIZE, Side::LEFT)->descending)->toBeTrue()
        ->and($order->clicked(SortColumn::SIZE, Side::RIGHT)->descending)->toBeFalse();
});
