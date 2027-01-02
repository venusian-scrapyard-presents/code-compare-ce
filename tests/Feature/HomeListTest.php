<?php

use App\Sessions\Session;
use App\Workspace\Workspace;
use Surface\Toolkits\UI\TKScrollView;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\StoredApp;

/*
 * The list of sessions on home as it is scrolled, with rows 28 points high and 2 apart.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = $this->app->make(Workspace::class);

    foreach (range(1, 12) as $number) {
        $this->workspace->start(Session::folders("/left{$number}", "/right{$number}"));
        $this->workspace->home();
    }

    $this->view = new ($this->app->make(Sharp::class)->view('components.home-view'))()->assign(['tab' => $this->workspace->active]);
    $this->keys = array_map(fn (Session $session) => $session->key(), $this->workspace->recent());

    // The list as the toolkit would have it, which says how far down it is.
    $this->down = 0;
    $list = Mockery::mock(TKScrollView::class);
    $list->shouldReceive('isRemoved')->andReturn(false);
    $list->shouldReceive('offset')->andReturnUsing(fn () => [0, $this->down]);
    $list->shouldReceive('scrollTo')->andReturnUsing(function (int $x, int $y) use ($list): TKScrollView {
        $this->down = $y;

        return $list;
    });
    $this->view->position()->bind($list);
    $this->top = fn (): int => $this->view->position()->offset()[1];
});

afterEach(fn () => StoredApp::end($this));

it('scrolls to a session that is chosen with the keys, no further than it takes', function () {
    $this->view->listResized(200, 100);
    $this->view->browser()->choose($this->keys[1]);
    expect(($this->top)())->toBe(0);

    // The sixth row ends at 178, and 100 points are seen.
    $this->view->browser()->choose($this->keys[5]);
    expect(($this->top)())->toBe(78);

    $this->view->browser()->choose($this->keys[0]);
    expect(($this->top)())->toBe(0);
});

it('leaves the list where it is for a session that is clicked, which stays under the pointer', function () {
    $this->view->listResized(200, 100);
    $this->view->click($this->keys[3]);

    expect(($this->top)())->toBe(0)->and($this->view->isChosen($this->keys[3]))->toBeTrue();
});

it('goes by the height that is seen now', function () {
    $this->view->listResized(200, 100);
    $this->view->scrolled(0, 0, 200, 60);
    $this->view->browser()->choose($this->keys[5]);

    expect(($this->top)())->toBe(118);
});

it('lists text comparisons among the folder ones, and opens them again', function () {
    [$left, $right] = [tempnam(sys_get_temp_dir(), 'one'), tempnam(sys_get_temp_dir(), 'two')];

    try {
        $this->workspace->start(Session::text($left, $right));
        $this->workspace->home();
        expect($this->workspace->recent()[0]->left)->toBe($left)->and(count($this->workspace->recent()))->toBe(count($this->keys) + 1);

        new App\Workspace\HomeBrowser($this->workspace, $this->workspace->active)->openShown();
        expect($this->workspace->active->kind())->toBe(App\Workspace\TabKind::TEXT)
            ->and($this->workspace->active->content->session->right)->toBe($right);
    } finally {
        unlink($left);
        unlink($right);
    }
});
