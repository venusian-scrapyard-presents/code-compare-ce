<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Settings;
use App\Gigs\ReadFolder;
use App\Sessions\AppSettings;
use App\Sessions\FolderSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\FolderReader;
use App\Workspace\SelectionCounter;
use App\Workspace\Workspace;
use Tests\Fixtures\ListingPool;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TurnedLoop;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->loop = TurnedLoop::make();
    $this->pool = new ListingPool($this->loop, new MemoryFolders(
        ['src' => ['a' => '10', 'b' => '10'], 'mine' => ['deep' => ['x' => '100', 'y' => '100']], 'c' => '1'],
        ['src' => ['a' => '20', 'b' => '10'], 'c' => '1'],
    ));
    $reader = new FolderReader($this->workspace, $this->pool, $this->loop, fn (string $path, Settings $settings) => new ReadFolder($path, $settings), tellEvery: 0.0);
    $this->open = function (DisplayFilter $display = DisplayFilter::ALL) use ($reader) {
        $tab = $this->workspace->start(Session::folders('/left', '/right', new FolderSettings(filters: new Filters($display))));
        $reader->follow($tab);
        $this->loop->turns(10);
        $tab->content->selection->selectAll();

        return $tab;
    };
});

afterEach(fn () => StoredApp::end($this));

it('counts a part each turn and tells after each', function () {
    $tab = ($this->open)();
    $tab->content->selection->select(MemoryFolders::row($tab->content->tree, 'src'));
    $counter = new SelectionCounter($this->workspace, $tab, $this->loop, rowsATurn: 1);
    $told = [];
    $counter->onChange(function () use ($counter, &$told) {
        $told[] = $counter->count->files[0];
    });
    $counter->start();
    expect([$counter->count->files, $counter->isCounting()])->toBe([[0, 0], true]);

    $this->loop->turns(12);
    expect(count($told))->toBeGreaterThan(3)
        ->and(array_last($told))->toBe(2)
        ->and([$counter->count->files, $counter->count->bytes, $counter->isCounting()])->toBe([[2, 2], [20, 30], false]);
});

it('has folders read that nobody has read, and counts what is in them', function () {
    $tab = ($this->open)();
    $counter = new SelectionCounter($this->workspace, $tab, $this->loop);
    $this->pool->holds = true;
    $counter->start();
    $this->loop->turns();

    // A folder that only one side has is not read by itself.
    expect([$counter->count->files, $counter->count->folders, $counter->isCounting()])->toBe([[3, 3], [2, 1], true])
        ->and($this->pool->asked)->toContain('/left/mine');

    $this->pool->holds = false;
    $this->pool->release();
    $this->loop->turns(20);
    expect([$counter->count->files, $counter->count->folders, $counter->count->bytes, $counter->isCounting()])
        ->toBe([[5, 3], [3, 1], [221, 31], false]);
});

it('counts anew with the hidden rows, and shows the last count until then', function () {
    $tab = ($this->open)(DisplayFilter::DIFFERENCES);
    $tab->content->selection->select(MemoryFolders::row($tab->content->tree, 'src'));
    $counter = new SelectionCounter($this->workspace, $tab, $this->loop);
    $counter->start();
    $this->loop->turns();
    expect([$counter->count->files, $counter->count->hasHidden])->toBe([[1, 1], true]);

    $counter->includeHidden(true);
    expect([$counter->count->files, $counter->isCounting()])->toBe([[1, 1], true]);
    $this->loop->turns();
    expect([$counter->count->files, $counter->isCounting()])->toBe([[2, 2], false]);
});

it('counts no more once it is stopped', function () {
    $tab = ($this->open)();
    $counter = new SelectionCounter($this->workspace, $tab, $this->loop, rowsATurn: 1);
    $told = 0;
    $counter->onChange(function () use (&$told) {
        $told++;
    });
    $counter->start();
    $counter->stop();
    $this->workspace->touch($tab);
    $this->loop->turns(4);

    expect($told)->toBe(0)->and($counter->isCounting())->toBeFalse();
});
