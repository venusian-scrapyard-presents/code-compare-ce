<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Tally;
use Tests\Fixtures\MemoryFolders;

beforeEach(function () {
    $this->tree = new MemoryFolders(
        ['src' => ['a' => '10', 'b' => '20'], 'only' => ['x' => '5'], 'c' => '3', 'link' => '->c'],
        ['src' => ['a' => '11'], 'c' => '4', 'd' => '7', 'link' => '->c'],
    )->readTree();
    $this->row = fn (string $name) => MemoryFolders::row($this->tree, $name);
    $this->visible = fn () => $this->tree->visible(0, $this->tree->visibleCount());
});

it('counts the files and folders that exist on a side, with their bytes', function () {
    expect(Tally::of([($this->row)('src'), ($this->row)('c'), ($this->row)('d'), ($this->row)('link')], Side::RIGHT))
        ->toEqual(new Tally(files: 3, folders: 1, bytes: 11 + 4 + 7));
});

it('counts the bytes of a file once when a folder above it is counted too', function () {
    $this->tree->open(($this->row)('src'));

    expect(Tally::of([($this->row)('src/a'), ($this->row)('src'), ($this->row)('src/b')], Side::LEFT))
        ->toEqual(new Tally(files: 2, folders: 1, bytes: 30));
});

it('says when a size is not known, and gives the bytes that are', function () {
    expect(Tally::of(($this->visible)(), Side::LEFT))->toEqual(new Tally(2, 2, 33, isComplete: false))
        ->and(Tally::of(($this->visible)(), Side::RIGHT)->isComplete)->toBeTrue();
});

it('counts nothing where there is nothing', function () {
    expect(Tally::of([], Side::LEFT))->toEqual(new Tally);
});

it('drops from a selection what a closed folder hides', function () {
    $selection = new Selection($this->tree);
    $this->tree->open(($this->row)('src'));
    $selection->selectAll();
    $this->tree->close(($this->row)('src'));
    $selection->keepVisible();

    expect($selection->rows())->toBe(($this->visible)());
});

it('drops from a selection what a filter hides', function () {
    $selection = new Selection($this->tree);
    $selection->select(($this->row)('link'));
    $selection->toggle(($this->row)('c'), Side::LEFT);
    $this->tree->applyFilters(new Filters(DisplayFilter::DIFFERENCES));
    $selection->keepVisible();

    expect($selection->rows())->toBe([($this->row)('c')])
        ->and($selection->has(($this->row)('c'), Side::RIGHT))->toBeFalse();
});

it('counts the files of both sides at once as it counts them a side at a time', function () {
    $this->tree->openAll();
    $files = array_values(array_filter(($this->visible)(), fn ($row) => ! $row->isFolder()));

    expect(Tally::ofFiles(($this->visible)()))->toEqual([Tally::of($files, Side::LEFT), Tally::of($files, Side::RIGHT)])
        // The folder on the left only was not read, so its file is not among the rows. A link counts as a file.
        ->and(Tally::ofFiles(($this->visible)())[0])->toEqual(new Tally(files: 4, folders: 0, bytes: 10 + 20 + 3));
});

it('counts a selected file only on the sides it is selected on', function () {
    $selection = new Selection($this->tree);
    $selection->select(($this->row)('c'), Side::LEFT);
    $selection->toggle(($this->row)('d'));
    $selection->toggle(($this->row)('src'));

    expect(Tally::ofFiles($selection->rows(), $selection))->toEqual([new Tally(files: 1, bytes: 3), new Tally(files: 1, bytes: 7)]);
});

it('says in the count of both sides when the size of a file is not known', function () {
    $this->tree->root->children[0]->pair = new App\Folders\Pair(new App\Folders\Entry('nameless', App\Folders\EntryKind::FILE), null);

    expect(Tally::ofFiles([$this->tree->root->children[0]])[0])->toEqual(new Tally(files: 1, isComplete: false));
});
