<?php

use App\Folders\Filters;
use App\Folders\NameFilter;
use App\Folders\ReadError;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\SortColumn;
use App\Folders\SortOrder;
use App\Gigs\ReadFolder;
use App\Sessions\AppSettings;
use App\Sessions\FolderSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\Change;
use App\Workspace\FolderReader;
use App\Workspace\Tab;
use App\Workspace\Workspace;
use Tests\Fixtures\ClockedLoop;
use Tests\Fixtures\ListingPool;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TurnedLoop;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->loop = TurnedLoop::make();
    $this->pool = new ListingPool($this->loop, new MemoryFolders(
        ['a' => ['one' => ['x' => '1']], 'b' => ['y' => '1'], 'only' => ['z' => '1'], 'f' => '1'],
        ['a' => ['one' => ['x' => '2']], 'b' => ['y' => '1'], 'f' => '1'],
    ));
    $this->reader = new FolderReader(
        $this->workspace,
        $this->pool,
        $this->loop,
        fn (string $path, Settings $settings) => new ReadFolder($path, $settings),
        atOnce: 2,
        tellEvery: 0.0,
    );
    $this->tab = $this->workspace->start(Session::folders('/left', '/right'));
    $this->told = 0;
    $this->workspace->onChange(function (Change $change, Tab $tab) {
        $this->told++;
    });
    $this->row = fn (string $name) => MemoryFolders::row($this->tab->content->tree, $name);
});

afterEach(fn () => StoredApp::end($this));

it('reads nothing for a tab until a view shows it', function () {
    $this->loop->turns(3);

    expect($this->pool->asked)->toBe([])
        ->and($this->tab->content->tree)->toBeNull();
});

it('begins the comparison with the settings of the session', function () {
    $settings = new FolderSettings(
        new Settings(timeTolerance: 5),
        new Filters(names: NameFilter::parse('-*.log')),
        new SortOrder(SortColumn::SIZE, Side::RIGHT),
    );
    $tab = $this->workspace->start(Session::folders('/left', '/right', $settings));
    $this->reader->follow($tab);
    $tree = $tab->content->tree;

    expect([$tree->settings, $tree->filters, $tree->order])->toBe([$settings->comparison, $settings->filters, $settings->sort]);
});

it('reads both sides of every folder the tree asks for, and says so as rows arrive', function () {
    $this->reader->follow($this->tab);
    expect($this->pool->asked)->toBe(['/left', '/right'])
        ->and($this->reader->current($this->tab))->toBe('/left')
        ->and($this->tab->content->tree->visibleCount())->toBe(0);

    $this->loop->turns(20);

    expect($this->tab->content->tree->isReading())->toBeFalse()
        ->and($this->reader->current($this->tab))->toBeNull()
        ->and(MemoryFolders::shown($this->tab->content->tree))->toBe(['a', 'b', 'only', 'f'])
        ->and($this->pool->asked)->toContain('/left/a/one', '/right/a/one')->not->toContain('/left/only')
        ->and($this->told)->toBeGreaterThan(1);
});

it('has the workers started when a comparison begins, however few folders it has', function () {
    expect($this->pool->warmed)->toBe(0);
    $this->reader->follow($this->tab);

    expect($this->pool->warmed)->toBe(2);
});

it('has no more folders read at a time than it was told', function () {
    $this->pool->holds = true;
    $this->reader->follow($this->tab);
    $this->pool->release();
    $this->loop->turns();

    // Two folders of two sides each, and the third only when one of them is done.
    expect($this->pool->asked)->toBe(['/left', '/right', '/left/a', '/right/a', '/left/b', '/right/b']);

    $this->pool->release('/left/a');
    $this->pool->release('/right/a');
    $this->loop->turns();
    expect(array_slice($this->pool->asked, 6))->toBe(['/left/a/one', '/right/a/one']);
});

it('shows a folder that is opened before folders that were waiting', function () {
    $this->pool->folders = new MemoryFolders(
        ['a' => [], 'b' => [], 'c' => [], 'd' => [], 'e' => ['here' => '1']],
        ['a' => [], 'b' => [], 'c' => [], 'd' => [], 'e' => ['here' => '1']],
    );
    $this->pool->holds = true;
    $this->reader->follow($this->tab);
    $this->pool->release();
    $this->loop->turns();

    $this->tab->content->tree->open(($this->row)('e'));
    $this->workspace->touch($this->tab);
    $this->pool->release();
    $this->loop->turns();
    $this->pool->release('/left/e');
    $this->pool->release('/right/e');
    $this->loop->turns();

    expect(MemoryFolders::shown($this->tab->content->tree))->toBe(['a', 'b', 'c', 'd', 'e', '  here'])
        ->and($this->tab->content->tree->isReading())->toBeTrue();
});

it('reads what a change asks for, such as a refresh', function () {
    $this->reader->follow($this->tab);
    $this->loop->turns(20);
    $this->pool->asked = [];
    $this->pool->folders->left['new'] = '1';

    $this->tab->content->tree->refresh();
    $this->workspace->touch($this->tab);
    $this->loop->turns(20);

    expect(array_slice($this->pool->asked, 0, 2))->toBe(['/left', '/right'])
        ->and($this->pool->asked)->toContain('/left/a', '/right/a/one', '/left/b')
        ->and(($this->row)('new'))->not->toBeNull();
});

it('begins again when a base folder changes, and drops what still comes for the old one', function () {
    $this->pool->holds = true;
    $this->reader->follow($this->tab);
    $old = $this->tab->content->tree;
    $this->workspace->changeSession($this->tab, Session::folders('/left/a', '/right'));
    $this->pool->release();
    $this->loop->turns();

    expect($this->tab->content->tree)->not->toBe($old)
        ->and($this->tab->content->tree->leftPath)->toBe('/left/a')
        ->and($old->root->isRead)->toBeFalse()
        ->and($this->pool->asked)->toContain('/left/a');
});

it('shows the first folder as soon as it is chosen, and compares anew when the second comes', function () {
    $tab = $this->workspace->start(Session::folders('', ''));
    $this->reader->follow($tab);
    expect($tab->content->tree)->toBeNull()
        ->and($this->pool->asked)->toBe([]);

    $this->workspace->changeSession($tab, Session::folders('/left', ''));
    $this->loop->turns();
    $alone = $tab->content->tree;
    $names = fn () => array_map(fn ($row) => [$row->name(), $row->status], $tab->content->tree->visible(0, 10));

    // Only the folder that is there was asked for, and everything in it is only there.
    expect($this->pool->asked)->toBe(['/left'])
        ->and($alone->root->isRead)->toBeTrue()
        ->and(array_column($names(), 0))->toBe(['a', 'b', 'only', 'f'])
        ->and(array_unique(array_map(fn ($row) => [is_null($row->entry(Side::LEFT)), is_null($row->entry(Side::RIGHT))], $alone->visible(0, 10)), SORT_REGULAR))->toBe([[false, true]])
        ->and($alone->path($alone->root, Side::RIGHT))->toBeNull()
        ->and($alone->placeOf(MemoryFolders::row($alone, 'f'), Side::RIGHT))->toBeNull();

    $this->workspace->changeSession($tab, Session::folders('/left', '/right'));
    $this->loop->turns();

    expect($tab->content->tree)->not->toBe($alone)
        ->and(array_slice($this->pool->asked, 0, 3))->toBe(['/left', '/left', '/right'])
        ->and(MemoryFolders::row($tab->content->tree, 'f')->entry(Side::RIGHT))->not->toBeNull();
});

it('says how long the first rows have been waited for, until they are there', function () {
    $comparison = $this->tab->content;
    expect($comparison->awaited())->toBeNull();

    $this->pool->holds = true;
    $this->reader->follow($this->tab);

    // The wait grows by as much as the clock it is given goes on.
    expect($comparison->awaited())->not->toBeNull()
        ->and($comparison->awaited(1_002.0) - $comparison->awaited(1_000.0))->toEqualWithDelta(2.0, 0.001);

    $this->pool->release();
    $this->loop->turns();
    expect($comparison->awaited())->toBeNull();

    // Rows that show stay while they are read again, and nothing is waited for.
    $this->pool->holds = true;
    $comparison->tree->refresh();
    $this->workspace->touch($this->tab);

    expect($comparison->tree->isReading())->toBeTrue()
        ->and($comparison->awaited())->toBeNull();
});

it('reads no more for a tab that was closed, or once the user stops it', function () {
    $this->pool->holds = true;
    $this->reader->follow($this->tab);
    $this->tab->content->tree->stop();
    $this->pool->release();
    $this->loop->turns();
    expect($this->pool->asked)->toBe(['/left', '/right'])
        ->and($this->reader->current($this->tab))->toBeNull();

    $this->tab->content->tree->refresh();
    $this->workspace->touch($this->tab);
    $this->workspace->close($this->tab);
    $this->pool->release();
    $this->loop->turns();
    expect($this->pool->asked)->toHaveCount(4);
});

it('shows a folder no worker could read as one that could not be opened', function () {
    $this->pool->isBroken = true;
    $this->reader->follow($this->tab);
    $this->loop->turns(4);
    $root = $this->tab->content->tree->root;

    expect($root->error(Side::LEFT))->toBe(ReadError::NOT_READABLE)
        ->and($root->error(Side::RIGHT))->toBe(ReadError::NOT_READABLE)
        ->and($this->tab->content->tree->isReading())->toBeFalse();
});

it('announces again only after the time between two announcements', function () {
    $loop = ClockedLoop::make();
    $pool = new ListingPool($loop, $this->pool->folders);
    $pool->holds = true;
    new FolderReader($this->workspace, $pool, $loop, fn (string $path, Settings $settings) => new ReadFolder($path, $settings), tellEvery: 3600.0)->follow($this->tab);
    $loop->advance(3600.0);
    $this->told = 0;

    $pool->release();
    $loop->turns(4);
    expect($this->tab->content->tree->visibleCount())->toBe(4)
        ->and($this->told)->toBe(0);

    $loop->advance(3600.0);
    expect($this->told)->toBe(1);
});

it('announces what arrives together once', function () {
    $this->pool->holds = true;
    $this->reader->follow($this->tab);
    $this->pool->release();
    $this->loop->turns();
    $this->told = 0;

    foreach (['/left/a', '/right/a', '/left/b', '/right/b'] as $path) {
        $this->pool->release($path);
    }

    $this->loop->turns();

    expect($this->told)->toBe(1);
});
