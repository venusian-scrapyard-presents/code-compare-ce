<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Tree;
use App\Sessions\AppSettings;
use App\Sessions\FolderSettings;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\Sessions;
use App\Text\Side as TextSide;
use App\Workspace\Change;
use App\Workspace\FolderComparison;
use App\Workspace\Home;
use App\Workspace\Tab;
use App\Workspace\TabKind;
use App\Workspace\TextComparison;
use App\Workspace\Workspace;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->sessions = new Sessions;
    $this->settings = new AppSettings;
    $this->workspace = new Workspace($this->sessions, $this->settings);
    $this->heard = [];
});

afterEach(fn () => StoredApp::end($this));

/** @return list<string> */
function tabTitles(Workspace $workspace): array
{
    return array_map(fn (Tab $tab) => $tab->title(), $workspace->tabs);
}

/** A folder comparison tab whose tree has been read. */
function readTab(Workspace $workspace): Tab
{
    $tab = $workspace->start(Session::folders('/left', '/right'));
    $tab->content->load(new MemoryFolders(
        ['src' => ['a.php' => '1'], 'only.txt' => '1', 'z.txt' => '1'],
        ['src' => ['a.php' => '2'], 'z.txt' => '2'],
    )->readTree());

    return $tab;
}

function rowNamed(Tab $tab, string $name): Row
{
    return MemoryFolders::row($tab->content->tree, $name);
}

it('opens with one home tab', function () {
    expect($this->workspace->tabs)->toHaveCount(1)
        ->and($this->workspace->active)->toBe($this->workspace->tabs[0])
        ->and($this->workspace->active->kind())->toBe(TabKind::HOME)
        ->and($this->workspace->active->title())->toBe('Home');
});

it('shows home in a new tab', function () {
    $first = $this->workspace->active;
    $second = $this->workspace->newTab();

    expect($this->workspace->tabs)->toBe([$first, $second])
        ->and($this->workspace->active)->toBe($second)
        ->and($second->kind())->toBe(TabKind::HOME)
        ->and($second->id)->not->toBe($first->id);
});

it('starts a comparison in place of home, in the same tab', function () {
    $home = $this->workspace->active;
    $tab = $this->workspace->start(Session::folders('/work/old', '/work/new'));

    expect($tab)->toBe($home)
        ->and($this->workspace->tabs)->toBe([$tab])
        ->and($tab->kind())->toBe(TabKind::FOLDERS)
        ->and($tab->content)->toBeInstanceOf(FolderComparison::class)
        ->and($tab->content->session->left)->toBe('/work/old')
        ->and($tab->content->session->openedAt)->not->toBeNull()
        ->and($tab->content->tree)->toBeNull()
        ->and($tab->title())->toBe('old ↔ new');
});

it('starts a comparison in a new tab when home is not showing', function () {
    $this->workspace->start(Session::folders('/a', '/b'));
    $this->workspace->start(Session::text('/a.txt', '/b.txt'));

    expect(tabTitles($this->workspace))->toBe(['a ↔ b', 'a.txt ↔ b.txt'])
        ->and($this->workspace->active->kind())->toBe(TabKind::TEXT)
        ->and($this->workspace->active->content->editing)->toBeNull();
});

it('holds the tree and its selection once they exist', function () {
    $tab = readTab($this->workspace);
    $tab->content->selection->selectAll();

    expect($tab->content->tree)->toBeInstanceOf(Tree::class)
        ->and($tab->content->selection->isEmpty())->toBeFalse();
});

it('holds the text being edited once it exists', function () {
    $tab = $this->workspace->start(Session::text('/a.txt', '/b.txt'));
    $tab->content->load($editing = EditedPairs::aligned(['a|a']));

    expect($tab->content->editing)->toBe($editing);
});

it('opens a file of a folder comparison in a new tab that remembers where it came from', function () {
    $folders = readTab($this->workspace);
    $row = rowNamed($folders, 'src/a.php');
    $tab = $this->workspace->openRow($folders, $row);

    expect($this->workspace->tabs)->toBe([$folders, $tab])
        ->and($this->workspace->active)->toBe($tab)
        ->and($tab->content)->toBeInstanceOf(TextComparison::class)
        ->and($tab->content->session->left)->toBe('/left/src/a.php')
        ->and($tab->content->session->right)->toBe('/right/src/a.php')
        ->and($this->workspace->folderTabOf($tab))->toBe($folders)
        ->and($this->workspace->rowOf($tab))->toBe($row);
});

it('opens a file that is on one side only with a new file at its place on the other', function () {
    $folders = readTab($this->workspace);
    $row = rowNamed($folders, 'only.txt');
    $tab = $this->workspace->openRow($folders, $row);

    expect($tab->content->session->left)->toBe('/left/only.txt')
        ->and($tab->content->session->right)->toBe('/right/only.txt')
        ->and($tab->content->isNew(TextSide::LEFT))->toBeFalse()
        ->and($tab->content->isNew(TextSide::RIGHT))->toBeTrue()
        ->and($this->workspace->rowOf($tab))->toBe($row)
        ->and($this->workspace->openRow($folders, $row))->toBe($tab);
});

it('gives the other side no place when its folder is not there', function () {
    $folders = $this->workspace->start(Session::folders('/left', '/right'));
    $folders->content->load(new MemoryFolders(['src' => ['a.php' => '1']], ['b.php' => '1'])->readTree());
    $folders->content->tree->open(rowNamed($folders, 'src'));
    new MemoryFolders(['src' => ['a.php' => '1']], ['b.php' => '1'])->finish($folders->content->tree);
    $row = rowNamed($folders, 'src/a.php');
    $tab = $this->workspace->openRow($folders, $row);

    expect($tab->content->session->right)->toBe('')
        ->and($tab->title())->toBe('a.php')
        ->and($this->workspace->rowOf($tab))->toBe($row);
});

it('keeps the place of a new file when another file is opened on the other side', function () {
    $folders = readTab($this->workspace);
    $tab = $this->workspace->openRow($folders, rowNamed($folders, 'only.txt'));

    $this->workspace->changeSession($tab, Session::text('/left/z.txt', '/right/only.txt'));
    expect($tab->content->isNew(TextSide::RIGHT))->toBeTrue()
        ->and($tab->content->isNew(TextSide::LEFT))->toBeFalse();

    $this->workspace->changeSession($tab, Session::text('/left/z.txt', '/right/typed.txt'));
    expect($tab->content->isNew(TextSide::RIGHT))->toBeFalse();
});

it('goes to the tab of a row that is already open', function () {
    $folders = readTab($this->workspace);
    $tab = $this->workspace->openRow($folders, rowNamed($folders, 'z.txt'));
    $this->workspace->activate($folders);

    expect($this->workspace->openRow($folders, rowNamed($folders, 'z.txt')))->toBe($tab)
        ->and($this->workspace->active)->toBe($tab)
        ->and($this->workspace->tabs)->toHaveCount(2);
});

it('refuses to open a folder row, or a row of another tab, as text', function () {
    $folders = readTab($this->workspace);
    $other = readTab($this->workspace);

    expect(fn () => $this->workspace->openRow($folders, rowNamed($folders, 'src')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->workspace->openRow($folders, rowNamed($other, 'z.txt')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->workspace->openRow($this->workspace->newTab(), rowNamed($folders, 'z.txt')))->toThrow(InvalidArgumentException::class);
});

it('knows no row once the folder comparison has another tree or is closed', function () {
    $folders = readTab($this->workspace);
    $first = $this->workspace->openRow($folders, rowNamed($folders, 'z.txt'));
    $folders->content->load(new MemoryFolders(['z.txt' => '1'], ['z.txt' => '2'])->readTree());

    expect($this->workspace->rowOf($first))->toBeNull()
        ->and($this->workspace->folderTabOf($first))->toBe($folders);

    $this->workspace->close($folders);

    expect($this->workspace->folderTabOf($first))->toBeNull()
        ->and($this->workspace->rowOf($first))->toBeNull();
});

it('goes to the open texts of a row after the folders were swapped, and not to a second tab of them', function () {
    $folders = readTab($this->workspace);
    $file = $this->workspace->openRow($folders, rowNamed($folders, 'z.txt'));
    $this->workspace->changeSession($folders, $folders->content->session->swapped());
    $tree = new Tree('/right', '/left');
    $read = $tree->nextReads()[0];
    $tree->arrive($read, Side::LEFT, MemoryFolders::level(['z.txt' => '2'], '/right'));
    $tree->arrive($read, Side::RIGHT, MemoryFolders::level(['z.txt' => '1'], '/left'));
    $folders->content->load($tree);

    expect($this->workspace->openRow($folders, $row = rowNamed($folders, 'z.txt')))->toBe($file)
        ->and($this->workspace->rowOf($file))->toBe($row)
        ->and($file->content->session->left)->toBe('/left/z.txt');
});

it('exchanges only the files of a text comparison', function () {
    expect(fn () => $this->workspace->swapTexts($this->workspace->start(Session::folders('/a', '/b'))))->toThrow(InvalidArgumentException::class);
});

it('knows no row of a tab that was not opened from one', function () {
    expect($this->workspace->rowOf($this->workspace->active))->toBeNull()
        ->and($this->workspace->rowOf($this->workspace->start(Session::text('/a', '/b'))))->toBeNull();
});

it('leaves one home tab when the last tab is closed', function () {
    $tab = $this->workspace->start(Session::folders('/a', '/b'));
    $this->workspace->close($tab);

    expect($this->workspace->tabs)->toHaveCount(1)
        ->and($this->workspace->tabs[0])->not->toBe($tab)
        ->and($this->workspace->active)->toBe($this->workspace->tabs[0])
        ->and($this->workspace->active->kind())->toBe(TabKind::HOME);
});

it('shows the tab to the right after closing the active one, or the left at the end', function () {
    [$a, $b, $c] = [$this->workspace->active, $this->workspace->newTab(), $this->workspace->newTab()];

    $this->workspace->activate($b);
    $this->workspace->close($b);
    expect($this->workspace->active)->toBe($c);

    $this->workspace->close($c);
    expect($this->workspace->active)->toBe($a);
});

it('returns to the folder comparison after closing a file opened from it', function () {
    $folders = readTab($this->workspace);
    $file = $this->workspace->openRow($folders, rowNamed($folders, 'z.txt'));
    $this->workspace->newTab();
    $this->workspace->activate($file);
    $this->workspace->close($file);

    expect($this->workspace->active)->toBe($folders);
});

it('stays where it is after closing another tab, and passes over one that is closed', function () {
    $first = $this->workspace->active;
    $second = $this->workspace->newTab();
    $this->workspace->close($first);
    $this->workspace->close($first);

    expect($this->workspace->tabs)->toBe([$second])
        ->and($this->workspace->active)->toBe($second);
});

it('goes through the tabs in both directions and around the ends', function () {
    [$a, $b, $c] = [$this->workspace->active, $this->workspace->newTab(), $this->workspace->newTab()];

    $this->workspace->next();
    expect($this->workspace->active)->toBe($a);

    $this->workspace->previous();
    expect($this->workspace->active)->toBe($c);

    $this->workspace->previous();
    expect($this->workspace->active)->toBe($b);
});

it('replaces the active tab with home', function () {
    $tab = $this->workspace->start(Session::folders('/a', '/b'));
    $this->workspace->home();

    expect($this->workspace->tabs)->toBe([$tab])
        ->and($tab->content)->toBeInstanceOf(Home::class);
});

it('puts the tabs in another order, the unnamed ones last, and says so once', function () {
    [$one, $two, $three] = [$this->workspace->active, $this->workspace->newTab(), $this->workspace->newTab()];
    $this->workspace->onChange(function (Change $change, Tab $tab) {
        $this->heard[] = [$change, $tab];
    });

    $this->workspace->reorder([$three->id, 999, $one->id]);
    $this->workspace->reorder([$three->id, $one->id, $two->id]);

    expect($this->workspace->tabs)->toBe([$three, $one, $two])
        ->and($this->workspace->active)->toBe($three)
        ->and($this->heard)->toBe([[Change::REORDERED, $three]]);
});

it('knows the remembered comparisons as they are after each change', function () {
    $titles = fn () => array_map(fn (Session $session) => $session->title(), $this->workspace->recent());
    expect($titles())->toBe([]);

    $this->workspace->start(Session::folders('/a', '/b'));
    expect($titles())->toBe(['a ↔ b']);

    $this->workspace->home();
    $this->workspace->start(Session::folders('/c', '/d'));
    $this->workspace->start(Session::text('/x.txt', '/y.txt'));
    expect($titles())->toBe(['x.txt ↔ y.txt', 'c ↔ d', 'a ↔ b']);

    $this->workspace->close($this->workspace->tabs[0]);
    $this->workspace->forget(Session::folders('/a', '/b'));
    expect($titles())->toBe(['c ↔ d', 'x.txt ↔ y.txt'])
        ->and($this->sessions->recent())->toHaveCount(1);
});

it('marks a tab as changed while it holds text that was not saved', function () {
    $tab = $this->workspace->start(Session::text('/a.txt', '/b.txt'));
    expect($tab->isChanged())->toBeFalse();

    $tab->content->load($editing = EditedPairs::aligned(['a|b']));
    expect($tab->isChanged())->toBeFalse();

    $editing->copy(TextSide::LEFT, [0]);
    expect($tab->isChanged())->toBeTrue();

    $editing->undo();
    expect($tab->isChanged())->toBeFalse();
});

it('finds a tab by its id', function () {
    expect($this->workspace->tab($this->workspace->active->id))->toBe($this->workspace->active)
        ->and($this->workspace->tab(999))->toBeNull();
});

it('remembers a session as soon as it starts, and its folders', function () {
    $this->workspace->start(Session::folders('/a', '/b'));

    expect($this->sessions->recent()[0]->title())->toBe('a ↔ b')
        ->and($this->settings->recentFolders())->toBe(['/a', '/b']);
});

it('moves a session to the top of the list when its tab closes or goes home', function () {
    $first = $this->workspace->start(Session::folders('/a', '/b'));
    $this->workspace->start(Session::folders('/c', '/d'));
    $this->workspace->close($first);
    expect($this->sessions->recent()[0]->title())->toBe('a ↔ b');

    $this->workspace->home();
    expect($this->sessions->recent()[0]->title())->toBe('c ↔ d')
        ->and($this->sessions->recent())->toHaveCount(2);
});

it('stores changed settings at once, and keeps the tree', function () {
    $tab = readTab($this->workspace);
    $tree = $tab->content->tree;
    $settings = new FolderSettings(filters: new Filters(DisplayFilter::DIFFERENCES));
    $this->workspace->changeSession($tab, $tab->content->session->with($settings));

    expect($tab->content->session->settings)->toBe($settings)
        ->and($tab->content->tree)->toBe($tree)
        ->and($this->sessions->recent()[0]->settings)->toEqual($settings);
});

it('starts over when a base folder changes, and remembers both comparisons', function () {
    $tab = readTab($this->workspace);
    $this->workspace->changeSession($tab, Session::folders('/left', '/other'));

    expect($this->workspace->tabs)->toBe([$tab])
        ->and($tab->content->tree)->toBeNull()
        ->and($tab->content->selection)->toBeNull()
        ->and($tab->title())->toBe('left ↔ other')
        ->and($this->sessions->recent())->toHaveCount(2)
        ->and($this->settings->recentFolders())->toBe(['/left', '/other', '/right']);
});

it('refuses to give a tab a session of another kind', function () {
    $tab = $this->workspace->start(Session::folders('/a', '/b'));

    expect(fn () => $this->workspace->changeSession($tab, Session::text('/a', '/b')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->workspace->changeSession($this->workspace->newTab(), Session::text('/a', '/b')))->toThrow(InvalidArgumentException::class);
});

it('does not remember a file opened from a folder comparison', function () {
    $folders = readTab($this->workspace);
    $file = $this->workspace->openRow($folders, rowNamed($folders, 'z.txt'));
    $this->workspace->changeSession($file, $file->content->session->with());
    $this->workspace->close($file);

    expect($this->sessions->recent(SessionKind::TEXT))->toBe([]);
});

it('does not remember a comparison until both sides are chosen', function () {
    $tab = $this->workspace->start(Session::folders('/a', ''));
    expect($this->sessions->recent())->toBe([])
        ->and($this->settings->recentFolders())->toBe(['/a']);

    $this->workspace->changeSession($tab, Session::folders('/a', '/b'));
    expect($this->sessions->recent())->toHaveCount(1);
});

it('says what changed, after it has changed', function () {
    $this->workspace->onChange(function (Change $change, Tab $tab) {
        $this->heard[] = [$change, $tab->title(), $this->workspace->active->title()];
    });

    $first = $this->workspace->start(Session::folders('/a', '/b'));
    $second = $this->workspace->newTab();
    $this->workspace->activate($first);
    $this->workspace->activate($first);
    $this->workspace->touch($first);
    $this->workspace->close($second);
    $this->workspace->home();
    $this->workspace->home();
    $this->workspace->next();

    expect($this->heard)->toBe([
        [Change::REPLACED, 'a ↔ b', 'a ↔ b'],
        [Change::OPENED, 'Home', 'Home'],
        [Change::ACTIVATED, 'a ↔ b', 'a ↔ b'],
        [Change::UPDATED, 'a ↔ b', 'a ↔ b'],
        [Change::CLOSED, 'Home', 'a ↔ b'],
        [Change::REPLACED, 'Home', 'Home'],
    ]);
});

it('has stored a session by the time it says so', function () {
    $this->workspace->onChange(function () {
        $this->heard[] = count($this->sessions->recent());
    });
    $this->workspace->start(Session::folders('/a', '/b'));

    expect($this->heard)->toBe([1]);
});

it('stops telling a listener that has left, even while it is telling the others', function () {
    $this->workspace->onChange(function () use (&$leave) {
        $this->heard[] = 'first';
        $leave();
    });
    $leave = $this->workspace->onChange(function () {
        $this->heard[] = 'second';
    });
    $this->workspace->newTab();

    expect($this->heard)->toBe(['first']);
});

it('has closed the tab and said so even when the session cannot be stored', function () {
    $tab = $this->workspace->start(Session::folders('/a', '/b'));
    $this->workspace->onChange(function (Change $change) {
        $this->heard[] = $change;
    });
    $this->app['db.schema']->drop('sessions');

    expect(fn () => $this->workspace->close($tab))->toThrow(Exception::class)
        ->and($this->workspace->active->kind())->toBe(TabKind::HOME)
        ->and($this->heard)->toBe([Change::CLOSED]);
});
