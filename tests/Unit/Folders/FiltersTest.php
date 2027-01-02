<?php

use App\Folders\ContentResult;
use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\FolderDisplay;
use App\Folders\NameFilter;
use App\Folders\ReadError;
use App\Folders\Side;
use App\Folders\Status;
use Tests\Fixtures\MemoryFolders;

function named(string $masks): Filters
{
    return new Filters(names: NameFilter::parse($masks));
}

it('follows the display filter table', function (DisplayFilter $filter, array $shown) {
    foreach (Status::cases() as $status) {
        expect($filter->shows($status))->toBe(in_array($status, $shown, true));
    }
})->with([
    'all' => [DisplayFilter::ALL, [
        Status::UNKNOWN, Status::SAME, Status::LEFT_NEWER, Status::RIGHT_NEWER, Status::DIFFERENT, Status::LEFT_ORPHAN, Status::RIGHT_ORPHAN,
    ]],
    'differences' => [DisplayFilter::DIFFERENCES, [
        Status::UNKNOWN, Status::LEFT_NEWER, Status::RIGHT_NEWER, Status::DIFFERENT, Status::LEFT_ORPHAN, Status::RIGHT_ORPHAN,
    ]],
    'same' => [DisplayFilter::SAME, [Status::UNKNOWN, Status::SAME]],
    'no orphans' => [DisplayFilter::NO_ORPHANS, [
        Status::UNKNOWN, Status::SAME, Status::LEFT_NEWER, Status::RIGHT_NEWER, Status::DIFFERENT,
    ]],
    'differences but no orphans' => [DisplayFilter::DIFFERENCES_NO_ORPHANS, [
        Status::UNKNOWN, Status::LEFT_NEWER, Status::RIGHT_NEWER, Status::DIFFERENT,
    ]],
    'orphans' => [DisplayFilter::ORPHANS, [Status::UNKNOWN, Status::LEFT_ORPHAN, Status::RIGHT_ORPHAN]],
    'left newer' => [DisplayFilter::LEFT_NEWER, [Status::UNKNOWN, Status::LEFT_NEWER]],
    'left newer and left orphans' => [DisplayFilter::LEFT_NEWER_AND_ORPHANS, [Status::UNKNOWN, Status::LEFT_NEWER, Status::LEFT_ORPHAN]],
    'left orphans' => [DisplayFilter::LEFT_ORPHANS, [Status::UNKNOWN, Status::LEFT_ORPHAN]],
    'right newer' => [DisplayFilter::RIGHT_NEWER, [Status::UNKNOWN, Status::RIGHT_NEWER]],
    'right newer and right orphans' => [DisplayFilter::RIGHT_NEWER_AND_ORPHANS, [Status::UNKNOWN, Status::RIGHT_NEWER, Status::RIGHT_ORPHAN]],
    'right orphans' => [DisplayFilter::RIGHT_ORPHANS, [Status::UNKNOWN, Status::RIGHT_ORPHAN]],
]);

it('shows everything but the Finder’s own files to begin with', function () {
    $filters = new Filters;

    expect($filters->display)->toBe(DisplayFilter::ALL)
        ->and((string) $filters->names)->toBe('-.DS_Store')
        ->and($filters->names->typed())->toBe('*.*');

    $tree = (new MemoryFolders(['.DS_Store' => '1', '.git' => [], 'vendor' => []], []))->readTree();

    expect(MemoryFolders::shown($tree))->toBe(['.git', 'vendor'])
        ->and(MemoryFolders::row($tree, '.DS_Store')->status)->toBe(Status::NONE);
});

it('shows folders whose set of statuses matches', function () {
    $folders = new MemoryFolders(
        ['mixed' => ['x' => '1', 'y' => '1'], 'plain' => ['x' => '1'], 'empty' => [], 'alone' => [], 'f' => '1'],
        ['mixed' => ['x' => '1', 'y' => '2'], 'plain' => ['x' => '1'], 'empty' => [], 'f' => '1'],
    );
    $tree = $folders->readTree();
    $tree->openAll();
    $folders->finish($tree);

    $tree->applyFilters(new Filters(DisplayFilter::DIFFERENCES));
    expect(MemoryFolders::shown($tree))->toBe(['alone', 'mixed', '  y']);

    $tree->applyFilters(new Filters(DisplayFilter::SAME));
    expect(MemoryFolders::shown($tree))->toBe(['empty', 'mixed', '  x', 'plain', '  x', 'f']);

    $tree->applyFilters(new Filters);
    expect($tree->visibleCount())->toBe(8);
});

describe('the three ways to show folders', function () {
    beforeEach(function () {
        $this->folders = new MemoryFolders(
            ['mixed' => ['x' => '1', 'y' => '1', 'none' => []], 'plain' => ['x' => '1'], 'empty' => ['deep' => []], 'alone' => [], 'gone' => ['z' => '1'], 'f' => '1'],
            ['mixed' => ['x' => '1', 'y' => '2', 'none' => []], 'plain' => ['x' => '1'], 'empty' => ['deep' => []], 'f' => '1'],
        );
        $this->shown = function (DisplayFilter $display, FolderDisplay $folders): array {
            $this->tree->applyFilters(new Filters($display, folders: $folders));

            return MemoryFolders::shown($this->tree);
        };
        $this->tree = $this->folders->readTree();
        $this->tree->openAll();
        $this->folders->finish($this->tree);
    });

    it('shows every folder whatever the display filter', function () {
        expect(($this->shown)(DisplayFilter::DIFFERENCES, FolderDisplay::ALWAYS))
            ->toBe(['alone', 'empty', '  deep', 'gone', '  z', 'mixed', '  none', '  y', 'plain'])
            ->and(($this->shown)(DisplayFilter::SAME, FolderDisplay::ALWAYS))
            ->toBe(['alone', 'empty', '  deep', 'gone', 'mixed', '  none', '  x', 'plain', '  x', 'f']);
    });

    it('has folders obey the display filter as files do, to begin with', function () {
        expect(new Filters()->folders)->toBe(FolderDisplay::STRUCTURE)
            ->and(($this->shown)(DisplayFilter::DIFFERENCES, FolderDisplay::STRUCTURE))->toBe(['alone', 'gone', '  z', 'mixed', '  y'])
            ->and(($this->shown)(DisplayFilter::ALL, FolderDisplay::STRUCTURE))->toHaveCount(12);
    });

    it('shows only the folders that hold a visible file', function () {
        expect(($this->shown)(DisplayFilter::ALL, FolderDisplay::FILES))->toBe(['gone', '  z', 'mixed', '  x', '  y', 'plain', '  x', 'f'])
            ->and(($this->shown)(DisplayFilter::DIFFERENCES, FolderDisplay::FILES))->toBe(['gone', '  z', 'mixed', '  y'])
            ->and(($this->shown)(DisplayFilter::SAME, FolderDisplay::FILES))->toBe(['mixed', '  x', 'plain', '  x', 'f']);
    });

    it('never shows a folder the name filter excludes', function (FolderDisplay $display) {
        $this->tree->applyFilters(new Filters(DisplayFilter::ALL, NameFilter::parse('-plain/'), $display));

        expect(MemoryFolders::shown($this->tree))->not->toContain('plain')->toContain('mixed');
    })->with(FolderDisplay::cases());

    it('hides a folder whose files the name filter excludes only when files alone are compared', function (FolderDisplay $display, bool $shows) {
        $this->tree->applyFilters(new Filters(DisplayFilter::ALL, NameFilter::parse('-x'), $display));

        expect(in_array('plain', MemoryFolders::shown($this->tree), true))->toBe($shows);
    })->with([[FolderDisplay::ALWAYS, true], [FolderDisplay::STRUCTURE, true], [FolderDisplay::FILES, false]]);
});

it('shows a folder that may hold files until it is read and found empty, with those above it', function () {
    $folders = new MemoryFolders(['a' => ['b' => []], 'locked' => ReadError::NOT_READABLE], ['a' => ['b' => []], 'locked' => []]);
    $tree = $folders->tree(filters: new Filters(folders: FolderDisplay::FILES));
    $tree->openAll();
    $folders->answer($tree, $tree->nextReads()[0]);
    expect(MemoryFolders::shown($tree))->toBe(['a', 'locked']);

    $folders->finish($tree);
    expect(MemoryFolders::shown($tree))->toBe(['locked']);
});

it('goes by what a refresh finds in a folder when files alone are compared', function () {
    $folders = new MemoryFolders(['a' => ['b' => ['x' => '1']]], ['a' => ['b' => ['x' => '1']]]);
    $tree = $folders->readTree(filters: new Filters(folders: FolderDisplay::FILES));
    expect(MemoryFolders::shown($tree))->toBe(['a']);

    $folders->left = $folders->right = ['a' => ['b' => []]];
    $tree->refresh([MemoryFolders::row($tree, 'a')]);
    $folders->finish($tree);
    expect(MemoryFolders::shown($tree))->toBe([]);
});

it('keeps an empty folder reachable under every filter that shows it', function () {
    $folders = new MemoryFolders(['a' => ['empty' => [], 'x' => '1']], ['a' => ['empty' => [], 'x' => '2']]);
    $tree = $folders->readTree(filters: new Filters(DisplayFilter::SAME));
    $tree->openAll();

    expect(MemoryFolders::shown($tree))->toBe(['a', '  empty']);
});

it('shows an unread folder until its result arrives', function () {
    $folder = ['a' => ['x' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->tree(filters: new Filters(DisplayFilter::DIFFERENCES));
    $folders->answer($tree, $tree->nextReads()[0]);

    expect(MemoryFolders::shown($tree))->toBe(['a']);

    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe([]);
});

it('hides a row found to be the same, and its folder with it', function () {
    $folders = new MemoryFolders(['a' => ['x' => '1@5000']], ['a' => ['x' => '1']]);
    $tree = $folders->readTree(filters: new Filters(DisplayFilter::DIFFERENCES));
    $tree->openAll();

    expect(MemoryFolders::shown($tree))->toBe(['a', '  x']);

    $tree->record(MemoryFolders::row($tree, 'a/x'), ContentResult::BINARY_SAME);

    expect(MemoryFolders::shown($tree))->toBe([]);
});

it('leaves excluded folders unread until the filter lets them in', function () {
    $folder = ['node_modules' => ['x' => '1'], 'src' => ['y' => '1']];
    $folders = new MemoryFolders($folder, $folder);
    $tree = $folders->readTree(filters: named('-node_modules/'));

    expect($folders->asked)->toBe(['/left', '/left/src'])
        ->and(MemoryFolders::shown($tree))->toBe(['src'])
        ->and($tree->root->count(Status::SAME))->toBe(1);

    $tree->applyFilters(named(''));
    $folders->finish($tree);

    expect($folders->asked)->toBe(['/left', '/left/src', '/left/node_modules'])
        ->and(MemoryFolders::shown($tree))->toBe(['node_modules', 'src'])
        ->and($tree->root->count(Status::SAME))->toBe(2);

    $tree->applyFilters(named('-node_modules/'));

    expect(MemoryFolders::shown($tree))->toBe(['src'])
        ->and($tree->root->count(Status::SAME))->toBe(1);
});

it('shows folders on the way to an included folder, and no others', function () {
    $folder = ['lib' => ['src' => ['a' => '1'], 'b' => '1'], 'docs' => ['c' => '1'], 'd' => '1'];
    $folders = new MemoryFolders([...$folder, 'only' => ['src' => ['e' => '1']]], $folder);
    $tree = $folders->readTree(filters: named('src/'));
    $tree->openAll();
    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe(['lib', '  src', '    a', 'only', '  src', '    e']);
});

it('brings back a folder when a refresh finds something included in it', function () {
    $folders = new MemoryFolders(['lib' => []], ['lib' => []]);
    $tree = $folders->readTree(filters: named('src/'));
    $lib = MemoryFolders::row($tree, 'lib');

    expect(MemoryFolders::shown($tree))->toBe([]);

    $folders->left = $folders->right = ['lib' => ['src' => ['a' => '1']]];
    $tree->refresh([$lib]);
    $folders->finish($tree);

    expect(MemoryFolders::shown($tree))->toBe(['lib']);
});

it('keeps folders without a matching file,because the structure is compared too', function () {
    $folder = ['docs' => ['a.txt' => '1'], 'a.php' => '1', 'b.txt' => '1'];
    $tree = (new MemoryFolders($folder, $folder))->readTree(filters: named('*.php'));

    expect(MemoryFolders::shown($tree))->toBe(['docs', 'a.php'])
        ->and(MemoryFolders::row($tree, 'docs')->statuses())->toBe([Status::SAME]);
});

it('keeps a pair of which only one side is filtered, and marks that side', function () {
    $settings = new App\Folders\Settings(ignoreExtensions: true);
    $tree = (new MemoryFolders(['a.txt' => '3'], ['a.log' => '3']))->readTree($settings, named('-*.log'));
    $row = MemoryFolders::row($tree, 'a.txt');

    expect(MemoryFolders::shown($tree))->toBe(['a.txt'])
        ->and($row->isFiltered(Side::LEFT))->toBeFalse()
        ->and($row->isFiltered(Side::RIGHT))->toBeTrue()
        ->and($row->status)->toBe(Status::SAME);
});
