<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Status;
use Tests\Fixtures\MemoryFolders;

beforeEach(function () {
    $this->folders = new MemoryFolders(['src' => ['a' => '1', 'b' => '1'], 'mine' => '1'], ['src' => ['a' => '2', 'b' => '1']]);
    $this->tree = $this->folders->readTree();
    $this->row = fn (string $name) => MemoryFolders::row($this->tree, $name);
});

it('counts an ignored row as the same, and as what it is again', function () {
    $this->tree->ignore([($this->row)('src/a'), ($this->row)('mine')], true);
    expect(($this->row)('src/a')->status)->toBe(Status::SAME)
        ->and($this->tree->root->statuses())->toBe([Status::SAME]);

    $this->tree->ignore([($this->row)('src/a')], false);
    expect(($this->row)('src/a')->status)->toBe(Status::DIFFERENT)
        ->and(($this->row)('mine')->status)->toBe(Status::SAME);
});

it('counts all that is in an ignored folder as the same', function () {
    $this->tree->ignore([($this->row)('src')], true);

    expect(($this->row)('src')->statuses())->toBe([Status::SAME])
        ->and(($this->row)('src/a')->isIgnored())->toBeTrue();
});

it('hides it among the differences, and keeps it ignored when the folders are read again', function () {
    $this->tree->applyFilters(new Filters(DisplayFilter::DIFFERENCES));
    $this->tree->ignore([($this->row)('src/a')], true);
    expect(MemoryFolders::shown($this->tree))->toBe(['mine']);

    $this->tree->refresh();
    $this->folders->finish($this->tree);
    expect(($this->row)('src/a')->status)->toBe(Status::SAME);
});
