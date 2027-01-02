<?php

use App\Folders\DisplayFilter;
use App\Folders\Filters;
use App\Folders\ReadError;
use App\Folders\Side;
use App\Sessions\AppSettings;
use App\Sessions\FolderSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\Change;
use App\Workspace\HomeBrowser;
use App\Workspace\Tab;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Tests\Fixtures\FolderFixture;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->sessions = new Sessions;
    $this->workspace = new Workspace($this->sessions, new AppSettings);
    $this->tab = $this->workspace->active;
    $this->home = new HomeBrowser($this->workspace, $this->tab);
    $this->made = new FolderFixture;
    [$this->old, $this->new] = [$this->made->folder('old'), $this->made->folder('new')];
    $this->remember = function (string $left, string $right): Session {
        $this->sessions->remember($session = Session::folders($this->made->folder($left), $this->made->folder($right)));

        return $session;
    };
    $this->titles = fn () => array_map(fn (Session $session) => $session->title(), $this->workspace->recent());
});

afterEach(function () {
    $this->made->remove();
    StoredApp::end($this);
});

it('shows nothing on a first launch, and says nothing is wrong', function () {
    expect(($this->titles)())->toBe([])
        ->and($this->home->shown())->toBeNull()
        ->and($this->tab->content->notice)->toBeNull()
        ->and($this->tab->content->missing)->toBeNull();
});

it('lists the comparisons by their two names, the last used first, and shows that one', function () {
    ($this->remember)('a/src', 'b/src');
    ($this->remember)('old', 'new');
    $this->sessions->remember(Session::text('/one.txt', '/two.txt'));

    expect(($this->titles)())->toBe(['one.txt ↔ two.txt', 'old ↔ new', 'a/src ↔ b/src'])
        ->and($this->home->shown()->title())->toBe('one.txt ↔ two.txt');
});

it('shows a session that is chosen, and opens it when it is chosen again', function () {
    $session = ($this->remember)('a', 'b');
    ($this->remember)('old', 'new');

    $this->home->choose($session->key());
    expect($this->home->shown()->title())->toBe('a ↔ b')
        ->and($this->tab->kind())->toBe(TabKind::HOME);

    $this->home->choose($session->key());
    expect($this->tab->kind())->toBe(TabKind::FOLDERS)
        ->and($this->tab->title())->toBe('a ↔ b');
});

it('only chooses the session at the top with the first click, though it was shown before', function () {
    $session = ($this->remember)('old', 'new');

    $this->home->choose($session->key());
    expect($this->tab->kind())->toBe(TabKind::HOME);
});

it('leaves a session alone that is no longer in the list', function () {
    $session = ($this->remember)('old', 'new');
    $this->home->choose($session->key());
    $this->workspace->forget($session);

    $this->home->choose($session->key());
    expect($this->home->shown())->toBeNull()
        ->and($this->tab->kind())->toBe(TabKind::HOME);
});

it('opens a session with the settings it was left with', function () {
    $settings = new FolderSettings()->with(filters: new Filters(DisplayFilter::DIFFERENCES));
    $this->sessions->remember(Session::folders($this->old, $this->new, $settings));

    $this->home->openShown();
    expect($this->tab->content->session->settings->filters->display)->toBe(DisplayFilter::DIFFERENCES);
});

it('compares two dropped folders in this tab, in the order they came', function () {
    $this->home->drop([$this->old, $this->new]);

    expect($this->workspace->tabs)->toBe([$this->tab])
        ->and($this->tab->kind())->toBe(TabKind::FOLDERS)
        ->and($this->tab->content->session->left)->toBe($this->old)
        ->and($this->tab->content->session->right)->toBe($this->new)
        ->and(($this->titles)())->toBe(['old ↔ new']);
});

it('puts one dropped folder on the left, and remembers nothing yet', function () {
    $this->home->drop([$this->old]);

    expect($this->tab->kind())->toBe(TabKind::FOLDERS)
        ->and($this->tab->content->session->left)->toBe($this->old)
        ->and($this->tab->content->session->right)->toBe('')
        ->and(($this->titles)())->toBe([]);
});

it('compares two dropped files as text', function () {
    $this->home->drop([$one = $this->made->file('one.txt', 3), $two = $this->made->file('two.txt', 3)]);

    expect($this->tab->kind())->toBe(TabKind::TEXT)
        ->and($this->tab->content->session->left)->toBe($one)
        ->and($this->tab->content->session->right)->toBe($two);
});

it('refuses any other drop with one line, and says so', function (array $names) {
    $this->made->folder('third');
    $this->made->file('one.txt');
    $heard = [];
    $this->workspace->onChange(function (Change $change, Tab $tab) use (&$heard) {
        $heard[] = [$change, $tab];
    });
    $this->home->drop(array_map($this->made->at(...), $names));

    expect($this->tab->kind())->toBe(TabKind::HOME)
        ->and($this->tab->content->notice)->toContain('two folders', 'two files')
        ->and($heard)->toBe([[Change::UPDATED, $this->tab]]);
})->with([
    'a folder and a file' => [['old', 'one.txt']],
    'three folders' => [['old', 'new', 'third']],
    'one file' => [['one.txt']],
    'something that is gone' => [['old', 'gone']],
    'nothing' => [[]],
]);

it('takes the refusal away with the next thing that is done', function () {
    $this->home->drop([]);
    $this->home->choose(($this->remember)('old', 'new')->key());

    expect($this->tab->content->notice)->toBeNull();
});

it('starts an empty comparison, called by its kind', function () {
    $this->home->openEmpty();

    expect($this->tab->kind())->toBe(TabKind::FOLDERS)
        ->and($this->tab->title())->toBe('Folder Compare')
        ->and(($this->titles)())->toBe([]);
});

it('allows the same folder on both sides, and warns of one inside the other', function () {
    $this->home->drop([$this->old, $this->old]);
    expect($this->tab->content->notice)->toBeNull();

    $this->workspace->home();
    $this->home->drop([$this->made->folder('old/deep/er'), $this->old]);
    expect($this->tab->kind())->toBe(TabKind::FOLDERS)
        ->and($this->tab->content->notice)->toBe('One of these folders is inside the other.');
});

it('does not take a folder for the inside of one whose name it begins with', function () {
    $this->home->drop([$this->old, $this->made->folder('older')]);

    expect($this->tab->content->notice)->toBeNull();
});

it('asks about a folder that is gone in place of opening the session', function () {
    ($this->remember)('old', 'new');
    rmdir($this->new);
    $this->home->openShown();

    $missing = $this->tab->content->missing;
    expect($this->tab->kind())->toBe(TabKind::HOME)
        ->and($missing->side)->toBe(Side::RIGHT)
        ->and($missing->path())->toBe($this->new)
        ->and($missing->reason)->toBe(ReadError::NOT_FOUND);
});

it('says that a file is not a folder', function () {
    $this->sessions->remember(Session::folders($this->made->file('one.txt'), $this->new));
    $this->home->openShown();

    expect($this->tab->content->missing->reason)->toBe(ReadError::NOT_A_FOLDER);
});

it('opens the session with the path as it was edited, and with its settings', function () {
    $settings = new FolderSettings()->with(filters: new Filters(DisplayFilter::SAME));
    $this->sessions->remember(Session::folders($this->old, $this->made->at('moved'), $settings));
    $this->home->openShown();

    $this->home->retry($this->made->at('nowhere'));
    expect($this->tab->content->missing->path())->toBe($this->made->at('nowhere'));

    $this->home->retry(' '.$this->new.'/ ');
    expect($this->tab->kind())->toBe(TabKind::FOLDERS)
        ->and($this->tab->content->session->left)->toBe($this->old)
        ->and($this->tab->content->session->right)->toBe($this->new)
        ->and($this->tab->content->session->settings->filters->display)->toBe(DisplayFilter::SAME);
});

it('asks about the second folder once the first is found', function () {
    $this->sessions->remember(Session::folders($this->made->at('x'), $this->made->at('y')));
    $this->home->openShown();
    expect($this->tab->content->missing->side)->toBe(Side::LEFT);

    $this->home->retry($this->old);
    expect($this->tab->content->missing->side)->toBe(Side::RIGHT)
        ->and($this->tab->content->missing->path())->toBe($this->made->at('y'));
});

it('asks again when the path was emptied', function () {
    $this->sessions->remember(Session::folders($this->old, $this->made->at('y')));
    $this->home->openShown();
    $this->home->retry('');

    expect($this->tab->content->missing->side)->toBe(Side::RIGHT);
});

it('goes back to home when the question is cancelled, and works on', function () {
    ($this->remember)('old', 'new');
    rmdir($this->new);
    $this->home->openShown();
    $this->home->cancel();

    expect($this->tab->content->missing)->toBeNull()
        ->and(($this->titles)())->toBe(['old ↔ new']);

    $this->home->drop([$this->old, $this->made->folder('third')]);
    expect($this->tab->title())->toBe('old ↔ third');
});

it('takes the session that is shown off the list, and nothing off the disk', function () {
    ($this->remember)('a', 'b');
    ($this->remember)('old', 'new');
    $this->home->forgetShown();

    expect(($this->titles)())->toBe(['a ↔ b'])
        ->and($this->home->shown()->title())->toBe('a ↔ b')
        ->and($this->old)->toBeDirectory();

    $this->home->forgetShown();
    $this->home->forgetShown();
    expect(($this->titles)())->toBe([]);
});

it('starts in its own tab, also when another was made active', function () {
    $this->workspace->newTab();
    $this->home->drop([$this->old, $this->new]);

    expect($this->tab->kind())->toBe(TabKind::FOLDERS)
        ->and($this->workspace->active)->toBe($this->tab)
        ->and($this->workspace->tabs)->toHaveCount(2);
});

it('goes to the next and the previous session and stops at the ends, opening none', function () {
    $last = ($this->remember)('a', 'b');
    $first = ($this->remember)('old', 'new');

    foreach ([$first, $last, $last] as $session) {
        $this->home->chooseNext();
        expect($this->tab->content->chosen)->toBe($session->key())
            ->and($this->tab->kind())->toBe(TabKind::HOME);
    }

    foreach ([$first, $first] as $session) {
        $this->home->choosePrevious();
        expect($this->tab->content->chosen)->toBe($session->key())
            ->and($this->tab->kind())->toBe(TabKind::HOME);
    }
});

it('begins with the last session when it is gone to backwards', function () {
    $last = ($this->remember)('a', 'b');
    ($this->remember)('old', 'new');

    $this->home->choosePrevious();
    expect($this->tab->content->chosen)->toBe($last->key());
});

it('goes nowhere in a list with nothing in it', function () {
    $this->home->chooseNext();
    $this->home->choosePrevious();

    expect($this->tab->content->chosen)->toBeNull();
});
