<?php

use App\Folders\Filters;
use App\Folders\NameFilter;
use App\Folders\Reach;
use Tests\Fixtures\MemoryFolders;

beforeEach(function () {
    $files = ['src' => ['a.log' => '1', 'b.txt' => '1', 'tmp' => ['x' => '1']], 'a.log' => '1', 'tmp' => ['y' => '1']];
    $this->tree = new MemoryFolders($files, $files)->readTree();
    $this->without = function (Reach $reach, string ...$rows): array {
        $filter = NameFilter::parse('')->excluding(...$reach->masks(array_map(fn (string $row) => MemoryFolders::row($this->tree, $row), $rows)));

        // As it is written down and read again with the session.
        $this->tree->applyFilters(new Filters(names: NameFilter::parse((string) $filter)));
        $this->tree->openAll();

        return array_map(trim(...), MemoryFolders::shown($this->tree));
    };
});

it('leaves out an item alone, its name wherever it is, or its kind of file', function (Reach $reach, array $left) {
    expect(($this->without)($reach, 'src/a.log'))->toBe($left);
})->with([
    'that one' => [Reach::PLACE, ['src', 'tmp', 'x', 'b.txt', 'tmp', 'y', 'a.log']],
    'the name' => [Reach::NAME, ['src', 'tmp', 'x', 'b.txt', 'tmp', 'y']],
    'the extension' => [Reach::EXTENSION, ['src', 'tmp', 'x', 'b.txt', 'tmp', 'y']],
]);

it('leaves out a folder with what is in it', function () {
    expect(($this->without)(Reach::PLACE, 'tmp'))->toBe(['src', 'tmp', 'x', 'a.log', 'b.txt', 'a.log'])
        ->and(($this->without)(Reach::NAME, 'tmp'))->toBe(['src', 'a.log', 'b.txt', 'a.log']);
});

it('takes a name for what it says, whatever characters are in it', function (string $name) {
    $files = [$name => '1', 'plain' => '1'];
    $this->tree = new MemoryFolders($files, $files)->readTree();

    expect(($this->without)(Reach::PLACE, $name))->toBe(['plain']);
})->with(['a*b', 'what?', '[x]', 'a;b', '-dash', ' space ', 'x[!a]']);

it('leaves no other file out with a name that looks like a mask', function () {
    $files = ['[ab]' => '1', 'a' => '1', '*' => '1', 'b' => '1'];
    $this->tree = new MemoryFolders($files, $files)->readTree();

    expect(($this->without)(Reach::PLACE, '[ab]', '*'))->toBe(['a', 'b']);
});
