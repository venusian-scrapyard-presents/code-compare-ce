<?php

use App\Commands\Registry;
use App\Folders\DisplayFilter;
use App\Folders\Listing;
use App\Folders\ReadError;
use App\Folders\Row;
use App\Folders\Runs\Progress;
use App\Folders\Side;
use App\Folders\SortColumn;
use App\Folders\Tree;
use App\Sessions\Session;
use App\Workspace\FolderComparison;
use App\Workspace\Questions;
use App\Workspace\ShownRun;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Toggle;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\ClockedLoop;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StandInWindow;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TwoFolders;

/*
 * What the folder view does with the pointer, the keyboard, menus and drops, and what it draws. Its canvas is
 * 1026 by 222 points: panes of 500 with a gutter of 26 between them, a header of 22 and ten rows of 20.
 */

beforeEach(function () {
    $this->loop = ClockedLoop::make();
    $this->questions = new AnsweredQuestions;
    $this->app = StoredApp::boot(function ($app): void {
        $app->registerInstance('event-loop', $this->loop);
        $app->registerInstance(Questions::class, $this->questions);
    });

    // No fonts are loaded here, which a view that is drawn would rightly log.
    $this->app['config']->set('logging.default', 'null');
    $this->workspace = $this->app->make(Workspace::class);
    $this->window = new StandInWindow;
    $this->folders = new TwoFolders;

    $this->open = function (array $left, array $right, ?Session $session = null): void {
        $this->tab = $this->workspace->start($session ?? Session::folders('/left', '/right'));
        $this->tab->content->load(new MemoryFolders($left, $right)->readTree());
        $class = $this->app->make(Sharp::class)->view('components.folder-view');
        $this->view = new $class()->assign(['tab' => $this->tab]);
        $this->name = $this->view->viewName();
        $this->window->putOnCanvas($this->view->sheet()->surface, $this->name, 1026, 222);
        $this->view->attached(1026, 222, 1.0);
        $this->window->hold($this->view, ["bar-{$this->tab->id}.filter.names"]);
        $this->loop->turns();
    };

    // The folder `a` is the first row, and the files `b`, `c` and `d` come after it.
    $this->openFour = fn () => ($this->open)(['a' => ['x' => '1'], 'b' => '1', 'c' => '1', 'd' => '1'], ['a' => ['x' => '1'], 'b' => '2', 'c' => '1', 'd' => '1']);
    $this->y = fn (int $position): float => 22.0 + 20.0 * $position + 10.0;
    $this->press = fn (float $x, float $y, PointerButton $button = PointerButton::LEFT, int $clicks = 1, Modifiers $with = new Modifiers) => $this->view->pressed($x, $y, $button, $clicks, $with);
    $this->release = fn (float $x, float $y) => $this->view->released($x, $y, PointerButton::LEFT, 1, new Modifiers);
    $this->move = fn (float $x, float $y, array $buttons = [PointerButton::LEFT]) => $this->view->moved($x, $y, $buttons, new Modifiers);
    $this->selected = fn (?Side $side = null): array => array_map(
        fn (Row $row) => $row->name(),
        array_values(array_filter($this->tab->content->selection->rows(), fn (Row $row) => is_null($side) || $this->tab->content->selection->has($row, $side))),
    );
});

afterEach(function () {
    $this->folders->remove();
    StoredApp::end($this);
});

it('selects the row that is clicked, on the side it is clicked on', function () {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(1));
    expect(($this->selected)(Side::LEFT))->toBe(['b'])->and(($this->selected)(Side::RIGHT))->toBe([]);

    ($this->press)(700.0, ($this->y)(2));
    expect(($this->selected)(Side::RIGHT))->toBe(['c'])->and(($this->selected)(Side::LEFT))->toBe([]);
});

it('adds a row with Command or Control and extends to one with Shift', function (Modifiers $adds) {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(1));
    ($this->press)(200.0, ($this->y)(3), with: $adds);
    expect(($this->selected)())->toBe(['b', 'd']);

    ($this->press)(200.0, ($this->y)(1));
    ($this->press)(200.0, ($this->y)(3), with: new Modifiers(shift: true));
    expect(($this->selected)())->toBe(['b', 'c', 'd']);
})->with(['Command' => new Modifiers(meta: true), 'Control' => new Modifiers(control: true)]);

it('clears the selection with a click below the rows, unless one is being added to it', function () {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(1));
    ($this->press)(200.0, ($this->y)(8), with: new Modifiers(meta: true));
    expect(($this->selected)())->toBe(['b']);

    ($this->press)(200.0, ($this->y)(8));
    expect(($this->selected)())->toBe([]);
});

it('opens and closes a folder with its expander, and selects nothing with that', function () {
    ($this->openFour)();
    ($this->press)(8.0, ($this->y)(0));
    expect(MemoryFolders::shown($this->tab->content->tree))->toBe(['a', '  x', 'b', 'c', 'd'])
        ->and(($this->selected)())->toBe([]);

    ($this->press)(8.0, ($this->y)(0));
    expect(MemoryFolders::shown($this->tab->content->tree))->toBe(['a', 'b', 'c', 'd']);
});

it('opens a file with a double-click', function () {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(1));
    ($this->press)(200.0, ($this->y)(1), clicks: 2);

    expect($this->workspace->active->kind())->toBe(TabKind::TEXT)
        ->and($this->workspace->active->content->session->right)->toBe('/right/b');
});

it('selects the rows the pointer passes over while the button is held', function () {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(1));
    ($this->move)(200.0, ($this->y)(3));
    expect(($this->selected)())->toBe(['b', 'c', 'd']);

    ($this->move)(200.0, ($this->y)(2));
    expect(($this->selected)())->toBe(['b', 'c']);

    ($this->release)(200.0, ($this->y)(2));
    ($this->move)(200.0, ($this->y)(3));
    expect(($this->selected)())->toBe(['b', 'c']);
});

it('does not go on selecting when the button was let go outside', function () {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(1));
    ($this->move)(200.0, ($this->y)(3), []);

    expect(($this->selected)())->toBe(['b']);
});

it('changes a column while its edge is dragged, and keeps the width once it is let go', function () {
    ($this->openFour)();
    $width = fn () => array_find($this->view->layout()->cells(Side::LEFT), fn (array $cell) => $cell[0] === SortColumn::SIZE)[2];
    $stored = fn () => $this->tab->content->session->settings->columns->sizeWidth;

    // The size begins at 220 and is 90 wide. Its edge goes 20 to the left.
    ($this->press)(220.0, 10.0);
    ($this->move)(200.0, 10.0);
    expect($width())->toBe(110.0)->and($stored())->not->toBe(110);

    ($this->release)(200.0, 10.0);
    expect($width())->toBe(110.0)->and($stored())->toBe(110);
});

it('sorts by the column whose header is clicked, and turns the order around with the next click', function () {
    ($this->openFour)();
    $click = function (): object {
        ($this->press)(250.0, 10.0);
        ($this->release)(250.0, 10.0);

        return $this->tab->content->session->settings->sort;
    };
    $first = $click();
    $second = $click();

    expect([$first->column, $first->side])->toBe([SortColumn::SIZE, Side::LEFT])
        ->and($second->column)->toBe(SortColumn::SIZE)
        ->and($second->descending)->toBe(! $first->descending)
        ->and($this->tab->content->tree->order)->toEqual($second);

    // A press that is let go on another header is none.
    ($this->press)(250.0, 10.0);
    ($this->release)(50.0, 10.0);
    expect($this->tab->content->session->settings->sort)->toEqual($second);
});

it('opens the menu of a row, which is selected by that, on the canvas', function () {
    ($this->openFour)();
    ($this->press)(700.0, ($this->y)(1), PointerButton::RIGHT);

    expect(($this->selected)(Side::RIGHT))->toBe(['b'])
        ->and($this->window->menuOn)->toEndWith("{$this->name}.panes.rows")
        ->and($this->window->menuIds())->toContain('folders.open-row', 'folders.compare-contents', 'folders.copy-left', 'folders.delete')
        ->and($this->window->menuIds())->not->toContain('folders.open-folder', 'folders.copy-right')
        ->and($this->window->menuIds(enabled: true))->toContain('folders.rename', 'folders.reveal', 'folders.mirror-left');

    // What is selected already stays so, with all that is selected beside it.
    ($this->press)(200.0, ($this->y)(0));
    ($this->press)(200.0, ($this->y)(2), with: new Modifiers(shift: true));
    ($this->press)(200.0, ($this->y)(1), PointerButton::RIGHT);
    expect(($this->selected)())->toBe(['a', 'b', 'c'])
        ->and($this->window->menuIds())->toContain('folders.open-folder');
});

it('opens no menu where there is no row', function () {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(8), PointerButton::RIGHT);
    ($this->press)(200.0, 10.0, PointerButton::RIGHT);

    expect($this->window->menu)->toBeNull();
});

it('scrolls by lines with a wheel, by points with a touchpad, and no further than the rows go', function () {
    ($this->open)($files = array_fill_keys(array_map(fn (int $number) => "file{$number}", range(1, 50)), '1'), $files);
    $top = fn () => $this->tab->content->viewport->top;
    $scroll = fn (float $by, bool $precise) => $this->view->scrolled(0.0, $by, $precise, 10.0, 50.0, new Modifiers);

    $scroll(-3.0, false);
    expect($top())->toBe(3.0);

    $scroll(-40.0, true);
    expect($top())->toBe(5.0);

    $scroll(1000.0, false);
    expect($top())->toBe(0.0);

    $this->view->scrollTo(1000.0);
    expect($top())->toBe(40.0);
});

it('goes through the rows with the keys, and to a name that is typed', function () {
    ($this->openFour)();
    $this->view->commanded(TextCommand::MOVE, TextMotion::DOWN);
    $this->view->commanded(TextCommand::MOVE, TextMotion::DOWN);
    expect(($this->selected)())->toBe(['b']);

    $this->view->typed('d');
    expect(($this->selected)())->toBe(['d']);
});

it('tells the commands of a selection once it has rested, and the status bar counts it', function () {
    ($this->openFour)();
    $told = 0;
    $this->workspace->onChange(function () use (&$told): void {
        $told++;
    });
    $all = $this->view->status();
    ($this->press)(200.0, ($this->y)(1));
    $this->loop->advance(0.09);
    ($this->press)(200.0, ($this->y)(2));
    $this->loop->advance(0.09);
    expect($told)->toBe(0);

    $this->loop->advance(0.01);
    expect($told)->toBe(1)
        ->and($this->view->status())->not->toBe($all)
        ->and($this->view->status()[0])->toContain('1')->toContain('selected');
});

it('has the keyboard while its canvas does, so that the keys of the menus reach the rows only then', function () {
    ($this->openFour)();
    $this->view->focused();
    expect($this->tab->content->hasKeyboard)->toBeTrue();

    $this->view->blurred();
    expect($this->tab->content->hasKeyboard)->toBeFalse();
});

it('takes the name filter with Return, and lets go of one that was not accepted', function () {
    ($this->openFour)();
    $this->view->typeFilter('b');
    expect($this->view->filterText())->toBe('b')
        ->and(MemoryFolders::shown($this->tab->content->tree))->toHaveCount(4);

    $this->view->restoreFilter();
    expect($this->view->filterText())->toBe('*.*');

    $this->view->acceptFilter('b;c');
    expect(MemoryFolders::shown($this->tab->content->tree))->toContain('b', 'c')->not->toContain('d')
        ->and($this->view->filterText())->toBe('b;c');
});

it('offers the filters that were used before in a menu, with the one that is on checked', function () {
    ($this->openFour)();
    $this->view->acceptFilter('b');
    $this->view->openFilters();
    $checked = array_values(array_filter($this->window->menu->items, fn (Toggle $item) => $item->checked));

    expect(array_column($this->window->menu->items, 'label'))->toBe(['*.*', 'b'])
        ->and(array_column($checked, 'label'))->toBe(['b']);

    $this->window->choose(null);
    expect($this->view->filterText())->toBe('b');

    $this->view->openFilters();
    $this->window->choose('name-filter.0');
    expect($this->view->filterText())->toBe('*.*')
        ->and(MemoryFolders::shown($this->tab->content->tree))->toHaveCount(4);
});

it('compares the folder whose path is accepted, and lets go of one that was not', function () {
    ($this->openFour)();
    $this->view->typePath(Side::RIGHT, '/elsewhere');
    expect($this->view->typedPath(Side::RIGHT))->toBe('/elsewhere')->and($this->view->typedPath(Side::LEFT))->toBe('/left');

    $this->view->restorePath(Side::RIGHT);
    expect($this->view->typedPath(Side::RIGHT))->toBe('/right');

    $this->view->acceptPath(Side::RIGHT, '/elsewhere');
    expect([$this->tab->content->session->left, $this->tab->content->session->right])->toBe(['/left', '/elsewhere']);
});

it('compares a folder that is dropped on a side, and two with each other', function () {
    ($this->openFour)();
    $this->view->typePath(Side::LEFT, 'half typed');
    $this->view->dropped(Side::LEFT, [$this->folders->at('left')]);
    expect($this->tab->content->session->left)->toBe($this->folders->at('left'))
        ->and($this->tab->content->session->right)->toBe('/right')
        ->and($this->view->typedPath(Side::LEFT))->toBe($this->folders->at('left'));

    $this->view->dropped(Side::LEFT, [$this->folders->at('right'), $this->folders->at('left')]);
    expect([$this->tab->content->session->left, $this->tab->content->session->right])->toBe([$this->folders->at('right'), $this->folders->at('left')]);
});

it('refuses a file that is dropped, and says what to drop', function () {
    ($this->openFour)();
    $this->view->dropped(Side::LEFT, [$this->folders->write('left/a.txt', 'one')]);

    expect($this->tab->content->session->left)->toBe('/left')
        ->and($this->tab->content->notice)->toStartWith('Drop one folder');
});

it('draws the selection, and the pane a folder is dragged over', function () {
    ($this->openFour)();
    $color = fn (string $name) => sprintf('#%s', strtoupper(ltrim($this->app['config']["colors.{$name}"], '#')));
    $plain = $this->window->frame($this->name);
    expect($plain)->not->toBe('');

    $this->view->hovered(Side::RIGHT);
    $this->loop->turns();
    $over = $this->window->frame($this->name);
    expect($over)->toContain('fill-rect 526 22 500 200')->and($plain)->not->toContain('fill-rect 526 22 500 200');

    $this->view->hovered(null);
    $this->loop->turns();
    expect($this->window->frame($this->name))->toBe($plain);

    ($this->press)(200.0, ($this->y)(1));
    $this->loop->turns();
    expect($this->window->frame($this->name))->not->toBe($plain);
});

it('says in a pane that it has no folder, why it could not be read, or that it is being read', function () {
    $said = fn () => Closure::bind(fn () => $this->scene()->messages, $this->view, $this->view::class)();

    ($this->open)(['a' => '1'], [], Session::folders('/left', ''));
    expect($said())->toBe([null, 'Drop a folder here']);

    // A folder that is read in a moment shows its rows, and no word comes before them.
    $this->workspace->newTab();
    ($this->openFour)();
    $comparison = $this->tab->content;
    $comparison->load($tree = new Tree('/left', '/right'));
    [$read] = $tree->nextReads();
    $beganAt = fn (float $at) => Closure::bind(fn () => $this->loadedAt = $at, $comparison, FolderComparison::class)();
    $beganAt(PHP_INT_MAX);
    expect($said())->toBe([null, null]);

    $beganAt(-1.0);
    expect($said())->toBe(['Reading…', 'Reading…']);

    $tree->arrive($read, Side::LEFT, new Listing('/left', [], ReadError::NOT_FOUND));
    $tree->arrive($read, Side::RIGHT, new Listing('/right', []));
    expect($said())->toBe([ReadError::NOT_FOUND->value, null]);
});

it('is rendered and drawn again when something else changes its tab, and not for another tab', function () {
    ($this->openFour)();
    $plain = $this->window->frame($this->name);
    $before = $this->window->renders;
    $this->app->make(Registry::class)->run('folders.show-differences');
    $this->loop->turns();

    expect($this->tab->content->session->settings->filters->display)->toBe(DisplayFilter::DIFFERENCES)
        ->and($this->window->renders)->toBeGreaterThan($before)
        ->and($this->window->frame($this->name))->not->toBe($plain);

    $before = $this->window->renders;
    $this->workspace->touch($this->workspace->newTab());
    $this->loop->turns();
    expect($this->window->renders)->toBe($before);
});

it('lists what a run could not do, as much as fits, and how many more there were', function () {
    ($this->openFour)();
    $run = new class extends ShownRun
    {
        public function name(): string
        {
            return 'Copy to Right';
        }

        public function stop(): void {}

        public function progress(): Progress
        {
            return new Progress(20, 20, null, null, null, 14);
        }

        public function line(): string
        {
            return '';
        }

        public function problems(int $most): array
        {
            return array_map(fn (int $number) => "file{$number}: It is in use.", range(1, $most));
        }

        public function isWorkingOn(Row $row): bool
        {
            return false;
        }
    };
    $this->view->tellProblems($run);
    $lines = explode("\n", $this->questions->questions[0]->detail);

    expect($this->questions->asked)->toBe(['14 errors in Copy to Right'])
        ->and($lines)->toHaveCount(13)
        ->and($lines[0])->toBe('file1: It is in use.')
        ->and(array_last($lines))->toBe('and 2 more');
});

it('compares with the row that is clicked next, and with none after Escape', function () {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(1));
    $this->app->make(Registry::class)->run('folders.compare-to');
    $this->view->commanded(TextCommand::CANCEL, null);
    ($this->press)(700.0, ($this->y)(2));
    expect($this->workspace->active)->toBe($this->tab)->and(($this->selected)(Side::RIGHT))->toBe(['c']);

    ($this->press)(200.0, ($this->y)(1));
    $this->app->make(Registry::class)->run('folders.compare-to');
    ($this->press)(200.0, ($this->y)(8));
    ($this->press)(513.0, ($this->y)(2));
    expect($this->workspace->active)->toBe($this->tab)->and($this->tab->content->comparesNext)->not->toBeNull();

    ($this->press)(700.0, ($this->y)(2));
    $session = $this->workspace->active->content->session;
    expect([$session->left, $session->right])->toBe(['/left/b', '/right/c']);
});

it('has the ways to open and to synchronize in menus of their own', function () {
    ($this->openFour)();
    ($this->press)(200.0, ($this->y)(1), PointerButton::RIGHT);
    $menus = array_values(array_filter($this->window->menu->items, fn (object $item) => $item instanceof Menu));

    expect(array_map(fn (Menu $menu) => [$menu->title, count($menu->items), $menu->enabled], $menus))
        ->toBe([['Open With', 3, true], ['Synchronize', 5, true]]);
});
