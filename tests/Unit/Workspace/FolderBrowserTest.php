<?php

use App\Folders\Row;
use App\Folders\Side;
use App\Folders\SortColumn;
use App\Folders\SortOrder;
use App\Sessions\AppSettings;
use App\Sessions\Columns;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\Change;
use App\Workspace\FolderBrowser;
use App\Workspace\Workspace;
use Tests\Fixtures\FolderFixture;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->tab = $this->workspace->start(Session::folders('/left', '/right'));

    // The rows, with every folder open: lib, lib/deep, lib/deep/z, lib/m, src, src/a, src/b, file2, file10, only, right.
    $this->folders = new MemoryFolders(
        ['lib' => ['deep' => ['z' => '1'], 'm' => '1'], 'src' => ['a' => '1', 'b' => '1'], 'file2' => '1', 'file10' => '1', 'only' => '1'],
        ['lib' => ['deep' => ['z' => '1'], 'm' => '1'], 'src' => ['a' => '1', 'b' => '1'], 'file2' => '2', 'file10' => '1', 'right' => '1'],
    );
    $this->tab->content->load($this->folders->readTree());
    $this->tab->content->viewport->hold(5, 4.0);
    $this->browser = new FolderBrowser($this->workspace, $this->tab);
    $this->row = fn (string $name): Row => MemoryFolders::row($this->tab->content->tree, $name);

    // The selected rows and the sides of each, in the order of the list.
    $this->selected = function (): array {
        $marks = [];

        foreach ($this->tab->content->tree->visible(0, $this->tab->content->tree->visibleCount()) as $row) {
            $sides = implode('', array_map(
                fn (Side $side) => $this->tab->content->selection->has($row, $side) ? $side->name[0] : '',
                Side::cases(),
            ));

            if ($sides !== '') {
                $marks[$row->name()] = $sides;
            }
        }

        return $marks;
    };
});

afterEach(fn () => StoredApp::end($this));

it('compares only what typed masks let in, and leaves no row selected that they hide', function () {
    $this->browser->click(($this->row)('src'), null);
    $this->browser->click(($this->row)('only'), null, toggle: true);
    $this->browser->filterNames('-file*; -src/');
    $filters = $this->tab->content->session->settings->filters;

    expect(MemoryFolders::shown($this->tab->content->tree))->toBe(['lib', 'only', 'right'])
        ->and($filters->names->typed())->toBe('-file*;-src/')
        ->and(($this->selected)())->toBe(['only' => 'LR']);

    $this->browser->filterNames('*.*');
    expect($this->tab->content->tree->visibleCount())->toBe(6)
        ->and(new Sessions()->recent()[0]->settings->filters->names->typed())->toBe('*.*');
});

it('selects the row that is clicked on its side, and on both in the gutter', function () {
    $this->browser->click(($this->row)('src'), Side::LEFT);
    expect(($this->selected)())->toBe(['src' => 'L']);

    $this->browser->click(($this->row)('file2'), null);
    expect(($this->selected)())->toBe(['file2' => 'LR']);
});

it('adds and removes a row with Command, and extends with Shift', function () {
    $this->browser->click(($this->row)('lib'), Side::LEFT);
    $this->browser->click(($this->row)('file2'), Side::RIGHT, toggle: true);
    expect(($this->selected)())->toBe(['lib' => 'L', 'file2' => 'R']);

    $this->browser->click(($this->row)('file2'), Side::RIGHT, toggle: true);
    expect(($this->selected)())->toBe(['lib' => 'L']);

    $this->browser->click(($this->row)('src'), Side::LEFT);
    $this->browser->click(($this->row)('file10'), Side::LEFT, extend: true);
    expect(($this->selected)())->toBe(['src' => 'L', 'file2' => 'L', 'file10' => 'L']);
});

it('selects what is swept over, on both sides once the gutter is crossed', function () {
    $this->browser->click(($this->row)('src'), Side::LEFT);
    $this->browser->swipe(2, Side::LEFT);
    expect(($this->selected)())->toBe(['src' => 'L', 'file2' => 'L']);

    $this->browser->swipe(2, Side::RIGHT);
    expect(($this->selected)())->toBe(['src' => 'LR', 'file2' => 'LR']);

    $this->browser->swipe(0, Side::LEFT);
    expect(($this->selected)())->toBe(['lib' => 'L', 'src' => 'L']);
});

it('adds what is swept over to the selection after a press that begins a group', function () {
    $this->browser->click(($this->row)('lib'), Side::LEFT);
    $this->browser->click(($this->row)('file2'), Side::LEFT, toggle: true);
    $this->browser->swipe(3, Side::LEFT);

    expect(array_keys(($this->selected)()))->toBe(['lib', 'file2', 'file10']);
});

it('scrolls after a sweep past the last row', function () {
    $this->browser->click(($this->row)('src'), Side::LEFT);
    $this->browser->swipe(99, Side::LEFT);

    expect(array_key_last(($this->selected)()))->toBe('right')
        ->and($this->tab->content->viewport->top)->toBe(2.0);
});

it('keeps the selection for the menu when the row is in it, and otherwise selects the row', function () {
    $this->tab->content->selection->selectAll();
    $all = ($this->selected)();
    $this->browser->clickForMenu(($this->row)('src'), Side::RIGHT);
    expect(($this->selected)())->toBe($all);

    $this->browser->click(($this->row)('lib'), Side::LEFT);
    $this->browser->clickForMenu(($this->row)('file2'), Side::RIGHT);
    expect(($this->selected)())->toBe(['file2' => 'R']);

    // The row is highlighted on its other side too, but the menu is for the side that was clicked.
    $this->browser->clickForMenu(($this->row)('file2'), Side::LEFT);
    expect(($this->selected)())->toBe(['file2' => 'L']);

    // On the gutter the menu is for both sides.
    $this->browser->clickForMenu(($this->row)('file2'), null);
    expect(($this->selected)())->toBe(['file2' => 'LR']);

    $this->browser->clickForMenu(($this->row)('file2'), Side::RIGHT);
    expect(($this->selected)())->toBe(['file2' => 'LR']);
});

it('selects nothing after a click under the last row', function () {
    $this->tab->content->selection->selectAll();
    $this->browser->clickNothing();

    expect(($this->selected)())->toBe([]);
});

it('goes down and up on the side of the current row, and stops at the ends', function () {
    $this->browser->move(1);
    expect(($this->selected)())->toBe(['lib' => 'L']);

    $this->browser->click(($this->row)('lib'), Side::RIGHT);
    $this->browser->move(1);
    expect(($this->selected)())->toBe(['src' => 'R']);

    $this->browser->move(-5);
    expect(($this->selected)())->toBe(['lib' => 'R']);

    $this->browser->moveTo(PHP_INT_MAX);
    expect(($this->selected)())->toBe(['right' => 'R']);
});

it('extends with Shift and the arrows, and shrinks again', function () {
    $this->browser->click(($this->row)('src'), Side::LEFT);
    $this->browser->move(1, extend: true);
    $this->browser->move(1, extend: true);
    expect(($this->selected)())->toBe(['src' => 'L', 'file2' => 'L', 'file10' => 'L']);

    $this->browser->move(-1, extend: true);
    expect(($this->selected)())->toBe(['src' => 'L', 'file2' => 'L']);
});

it('moves by pages and keeps the row in sight', function () {
    $this->browser->click(($this->row)('lib'), Side::LEFT);
    $this->browser->page(1);
    expect(($this->selected)())->toBe(['file10' => 'L'])
        ->and($this->tab->content->viewport->top)->toBe(0.0);

    $this->browser->page(1);
    expect(($this->selected)())->toBe(['right' => 'L'])
        ->and($this->tab->content->viewport->top)->toBe(2.0);
});

it('opens a folder with Right, then goes to the right side', function () {
    $this->browser->click(($this->row)('src'), Side::LEFT);
    $this->browser->right();
    expect(($this->row)('src')->isOpen)->toBeTrue()
        ->and(($this->selected)())->toBe(['src' => 'L']);

    $this->browser->right();
    expect(($this->selected)())->toBe(['src' => 'R']);
});

it('goes with Left to the left side, then to the folder above, and closes that', function () {
    $this->browser->toggle(($this->row)('src'));
    $this->browser->click(($this->row)('src/b'), Side::RIGHT);

    $this->browser->left();
    expect(($this->selected)())->toBe(['b' => 'L']);

    $this->browser->left();
    expect(($this->selected)())->toBe(['src' => 'L']);

    $this->browser->left();
    expect(($this->row)('src')->isOpen)->toBeFalse()
        ->and(($this->selected)())->toBe(['src' => 'L']);

    $this->browser->left();
    expect(($this->selected)())->toBe(['src' => 'L']);
});

it('selects a folder that is closed over the selected rows, on their side', function () {
    $this->browser->toggle(($this->row)('src'));
    $this->browser->click(($this->row)('src/a'), Side::RIGHT);
    $this->browser->toggle(($this->row)('src'));

    expect(($this->selected)())->toBe(['src' => 'R']);
});

it('leaves no hidden row selected when a folder closes over some of them', function () {
    $this->browser->toggle(($this->row)('src'));
    $this->tab->content->selection->selectAll();
    $this->browser->toggle(($this->row)('src'));

    expect($this->tab->content->selection->rows())->toHaveCount(6)
        ->and($this->tab->content->selection->has(($this->row)('src/a')))->toBeFalse();
});

it('goes to the name that is typed, further with each letter, and starts over after a pause', function () {
    $this->browser->type('f', 10.0);
    expect(($this->selected)())->toBe(['file2' => 'L']);

    $this->browser->type('i', 10.4);
    $this->browser->type('l', 10.8);
    expect(($this->selected)())->toBe(['file2' => 'L']);

    $this->browser->type('e1', 11.2);
    expect(($this->selected)())->toBe(['file10' => 'L']);

    $this->browser->type('F', 12.5);
    expect(($this->selected)())->toBe(['file2' => 'L']);
});

it('finds only names on the side it is on, and stays when nothing fits', function () {
    $this->browser->type('r', 1.0);
    expect(($this->selected)())->toBe([]);

    $this->browser->click(($this->row)('lib'), Side::RIGHT);
    $this->browser->type('r', 5.0);
    expect(($this->selected)())->toBe(['right' => 'R']);

    $this->browser->type('q', 9.0);
    $this->browser->type(' ', 19.0);
    expect(($this->selected)())->toBe(['right' => 'R']);
});

it('sorts by a column on a side, then the other way, and the session remembers it', function () {
    $this->browser->sortBy(SortColumn::NAME, Side::LEFT);
    expect($this->tab->content->session->settings->sort)->toEqual(new SortOrder(descending: true))
        ->and($this->tab->content->tree->order)->toEqual(new SortOrder(descending: true));

    $this->browser->sortBy(SortColumn::SIZE, Side::RIGHT);
    $remembered = new Sessions()->recent()[0]->settings->sort;

    expect($remembered)->toEqual(new SortOrder(SortColumn::SIZE, Side::RIGHT))
        ->and(array_slice(MemoryFolders::shown($this->tab->content->tree), 2, 3))->toBe(['file10', 'right', 'file2']);
});

it('has the session remember the widths of the columns', function () {
    $this->browser->resizeColumns(new Columns(sizeWidth: 120));

    expect(new Sessions()->recent()[0]->settings->columns)->toEqual(new Columns(sizeWidth: 120))
        ->and($this->tab->content->tree)->not->toBeNull();
});

it('begins a new comparison when a folder on one side changes, with the same settings', function () {
    $this->browser->sortBy(SortColumn::SIZE, Side::LEFT);
    $this->browser->compare(Side::RIGHT, ' /elsewhere/ ');
    $session = $this->tab->content->session;

    expect([$session->left, $session->right])->toBe(['/left', '/elsewhere'])
        ->and($session->settings->sort->column)->toBe(SortColumn::SIZE)
        ->and($this->tab->content->tree)->toBeNull();

    $this->browser->compare(Side::LEFT, '~/code');
    expect($this->tab->content->session->left)->toBe(getenv('HOME') === false ? '~/code' : getenv('HOME').'/code');
});

it('reads the folder again when its path is accepted unchanged', function () {
    $tree = $this->tab->content->tree;
    $this->browser->compare(Side::LEFT, '/left');

    expect($this->tab->content->tree)->toBe($tree)
        ->and($tree->isReading())->toBeTrue();
});

it('takes one dropped folder for a side and two for both, and refuses anything else', function () {
    $made = new FolderFixture;
    [$one, $two, $file] = [$made->folder('one'), $made->folder('two'), $made->file('file')];
    $paths = fn () => [$this->tab->content->session->left, $this->tab->content->session->right];
    $told = 0;
    $this->workspace->onChange(function (Change $change) use (&$told) {
        $told++;
    });

    try {
        $this->browser->drop(Side::RIGHT, [$one]);
        expect($paths())->toBe(['/left', $one]);

        foreach ([[$file], [$one, $file], [$one, $two, $one], []] as $refused) {
            $this->browser->drop(Side::LEFT, $refused);
            expect($paths())->toBe(['/left', $one])
                ->and($this->tab->content->notice)->toContain('Drop one folder');
        }

        expect($told)->toBe(5);

        $this->browser->drop(Side::LEFT, [$two, $one]);
        expect($paths())->toBe([$two, $one])
            ->and($this->tab->content->notice)->toBeNull();
    } finally {
        $made->remove();
    }
});

it('does nothing with keys before a comparison has begun', function () {
    $this->browser->compare(Side::LEFT, '/other');

    $this->browser->move(1);
    $this->browser->page(1);
    $this->browser->left();
    $this->browser->right();
    $this->browser->type('a', 1.0);
    $this->browser->clickNothing();

    expect($this->tab->content->tree)->toBeNull();
});
