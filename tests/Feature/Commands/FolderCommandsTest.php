<?php

use App\Commands\Command;
use App\Commands\FileCommands;
use App\Commands\FolderCommands;
use App\Commands\Group;
use App\Commands\Registry;
use App\Commands\Submenu;
use App\Commands\UnavailableCommands;
use App\Folders\Alterations\Alteration;
use App\Folders\ContentResult;
use App\Folders\Contents\Method;
use App\Folders\Deletion\Task as DeletionTask;
use App\Folders\DisplayFilter;
use App\Folders\FolderDisplay;
use App\Folders\Row;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Transfers\Task;
use App\Gigs\AlterItem;
use App\Gigs\CompareContents;
use App\Gigs\DeleteItem;
use App\Gigs\RemoveEmptyFolders;
use App\Gigs\TransferItem;
use App\Gigs\WriteReport;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Text\Reporting\Order;
use App\Text\Side as TextSide;
use App\Workspace\Alterations;
use App\Workspace\Change;
use App\Workspace\ContentAnswer;
use App\Workspace\ContentCompare;
use App\Workspace\Deletions;
use App\Workspace\FileReports;
use App\Workspace\FolderTransfers;
use App\Workspace\OutsideApps;
use App\Workspace\Synchronizations;
use App\Workspace\TabKind;
use App\Workspace\Transfers;
use App\Workspace\Workspace;
use Tests\Fixtures\AnsweredContentQuestion;
use Tests\Fixtures\AnsweredDeleteQuestion;
use Tests\Fixtures\AnsweredFolderQuestion;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\AnsweredTransferQuestion;
use Tests\Fixtures\FolderTrash;
use Tests\Fixtures\HeldClipboard;
use Tests\Fixtures\HeldPool;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TurnedLoop;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->loop = TurnedLoop::make();
    $this->question = new AnsweredContentQuestion;
    $this->all = FolderCommands::all(
        new ContentCompare(
            $this->workspace, new AppSettings, $this->question, $this->pool = new HeldPool($this->loop), $this->loop, fn (mixed ...$pair) => new CompareContents(...$pair),
        ),
        new Transfers(
            $this->workspace, new AnsweredTransferQuestion, $this->pool, $this->loop, fn (Task $task) => new TransferItem($task), fn (mixed ...$folders) => new RemoveEmptyFolders(...$folders),
        ),
        new Deletions(
            $this->workspace, new AppSettings, new AnsweredDeleteQuestion, new FolderTrash(sys_get_temp_dir()), $this->pool, $this->loop, fn (DeletionTask $task) => new DeleteItem($task),
        ),
    );
    $asks = new AnsweredFolderQuestion;
    $files = new FileCommands(
        new Alterations($this->workspace, $asks, $this->pool, $this->loop, fn (Alteration $alteration) => new AlterItem($alteration), new DateTimeZone('UTC')),
        new FolderTransfers($this->workspace, $asks, $this->pool, $this->loop, fn (Task $task) => new TransferItem($task), fn (mixed ...$folders) => new RemoveEmptyFolders(...$folders)),
        new Synchronizations(
            $this->workspace, new AppSettings, $asks, new FolderTrash(sys_get_temp_dir()), $this->pool, $this->loop,
            fn (Task $task) => new TransferItem($task), fn (DeletionTask $task) => new DeleteItem($task),
        ),
        new FileReports($this->workspace, $asks, new AnsweredQuestions, $this->pool, $this->loop, fn (Order $order) => new WriteReport($order)),
        new OutsideApps($this->workspace, $asks, $this->pool, $this->loop), $asks, new HeldClipboard,
    );
    $this->commands = new Registry($this->workspace)->add(...$this->all, ...$files->all(), ...new UnavailableCommands(new AnsweredQuestions)->all());
    $this->tab = $this->workspace->start(Session::folders('/left', '/right'));

    // The rows at first: lib, src, big, gone, new, same.
    $this->folders = new MemoryFolders(
        ['lib' => ['deep' => ['z' => '1'], 'm' => '1'], 'src' => ['a' => '1', 'b' => '2'], 'big' => '10', 'gone' => '1', 'same' => '1'],
        ['lib' => ['deep' => ['z' => '1'], 'm' => '1'], 'src' => ['a' => '1', 'b' => '3'], 'big' => '11', 'new' => '1', 'same' => '1'],
    );
    $this->tab->content->load($this->folders->readTree());
    $this->tree = $this->tab->content->tree;
    $this->selection = $this->tab->content->selection;
    $this->row = fn (string $name): Row => MemoryFolders::row($this->tree, $name);
    $this->run = fn (string $command) => $this->commands->run("folders.{$command}");
    $this->can = fn (string $command) => $this->commands->isEnabled("folders.{$command}");
    $this->shown = fn () => array_map(trim(...), MemoryFolders::shown($this->tree));
    $this->names = fn () => array_map(fn (Row $row) => $row->name(), $this->selection->rows());
});

afterEach(fn () => StoredApp::end($this));

it('belongs to folder comparisons, and needs one that has begun', function () {
    foreach ($this->all as $command) {
        expect($command->tab)->toBe(TabKind::FOLDERS)
            ->and($command->id)->toStartWith('folders.');
    }

    $this->workspace->changeSession($this->tab, Session::folders('/left', '/other'));
    $enabled = array_filter($this->all, fn (Command $command) => $this->commands->isEnabled($command->id));

    // These only change the session.
    expect(array_column($enabled, 'id'))->toEqualCanonicalizing([
        'folders.show-all', 'folders.show-differences', 'folders.show-same', 'folders.ignore-unimportant', 'folders.swap-sides',
        'folders.always-show-folders', 'folders.compare-structure', 'folders.only-files',
        'folders.show-differences-no-orphans', 'folders.show-no-orphans', 'folders.show-orphans', 'folders.show-left-newer',
        'folders.show-left-newer-orphans', 'folders.show-left-orphans', 'folders.show-right-newer',
        'folders.show-right-newer-orphans', 'folders.show-right-orphans',
    ]);
});

it('has a menu for a row made of its own commands', function () {
    $ids = array_merge(...array_map(fn (string|Submenu $one) => $one instanceof Submenu ? $one->ids : [$one], array_merge(...FolderCommands::contextMenu())));

    expect(array_filter($ids, $this->commands->has(...)))->toBe($ids)
        ->and($ids)->toBe(array_unique($ids));
});

it('selects every visible row, or every visible file', function () {
    ($this->run)('select-all');
    expect(($this->names)())->toBe(['lib', 'src', 'big', 'gone', 'new', 'same'])
        ->and($this->selection->has(($this->row)('lib'), Side::RIGHT))->toBeTrue();

    ($this->run)('select-all-files');
    expect(($this->names)())->toBe(['big', 'gone', 'new', 'same']);
});

it('limits the selection to a side, and inverts it', function () {
    expect(($this->can)('select-left'))->toBeFalse();

    $this->selection->select(($this->row)('big'));
    ($this->run)('select-right');
    expect($this->selection->has(($this->row)('big'), Side::LEFT))->toBeFalse();

    ($this->run)('invert-selection');
    expect($this->selection->has(($this->row)('big'), Side::LEFT))->toBeTrue()
        ->and($this->selection->has(($this->row)('big'), Side::RIGHT))->toBeFalse()
        ->and(($this->names)())->toHaveCount(6);
});

it('shows all, differences or same, checks which, and remembers it', function () {
    expect($this->commands->isChecked('folders.show-all'))->toBeTrue();

    ($this->run)('show-differences');
    expect(($this->shown)())->toBe(['src', 'big', 'gone', 'new'])
        ->and($this->commands->isChecked('folders.show-differences'))->toBeTrue()
        ->and($this->commands->isChecked('folders.show-all'))->toBeFalse()
        ->and(new Sessions()->recent()[0]->settings->filters->display)->toBe(DisplayFilter::DIFFERENCES);

    ($this->run)('show-same');
    expect(($this->shown)())->toBe(['lib', 'src', 'same']);
});

it('shows one kind of difference from the menu of Diffs, and remembers it', function (string $command, DisplayFilter $filter, array $shown) {
    $this->tab->content->load($this->tree = new MemoryFolders(
        ['differs' => '1', 'left-newer' => '1@5000', 'left-only' => '1', 'right-newer' => '1', 'same' => '1'],
        ['differs' => '2', 'left-newer' => '1', 'right-newer' => '1@5000', 'right-only' => '1', 'same' => '1'],
    )->readTree());
    ($this->run)($command);

    expect(($this->shown)())->toBe($shown)
        ->and($this->commands->isChecked("folders.{$command}"))->toBeTrue()
        ->and($this->commands->isChecked('folders.show-all'))->toBeFalse()
        ->and(new Sessions()->recent()[0]->settings->filters->display)->toBe($filter);
})->with([
    ['show-differences-no-orphans', DisplayFilter::DIFFERENCES_NO_ORPHANS, ['differs', 'left-newer', 'right-newer']],
    ['show-no-orphans', DisplayFilter::NO_ORPHANS, ['differs', 'left-newer', 'right-newer', 'same']],
    ['show-orphans', DisplayFilter::ORPHANS, ['left-only', 'right-only']],
    ['show-left-newer', DisplayFilter::LEFT_NEWER, ['left-newer']],
    ['show-left-newer-orphans', DisplayFilter::LEFT_NEWER_AND_ORPHANS, ['left-newer', 'left-only']],
    ['show-left-orphans', DisplayFilter::LEFT_ORPHANS, ['left-only']],
    ['show-right-newer', DisplayFilter::RIGHT_NEWER, ['right-newer']],
    ['show-right-newer-orphans', DisplayFilter::RIGHT_NEWER_AND_ORPHANS, ['right-newer', 'right-only']],
    ['show-right-orphans', DisplayFilter::RIGHT_ORPHANS, ['right-only']],
]);

it('shows folders in one of three ways, whichever files are shown, and remembers it', function () {
    ($this->run)('show-differences');
    expect($this->commands->isChecked('folders.compare-structure'))->toBeTrue();

    ($this->run)('always-show-folders');
    $filters = new Sessions()->recent()[0]->settings->filters;
    expect(($this->shown)())->toBe(['lib', 'src', 'big', 'gone', 'new'])
        ->and($this->commands->isChecked('folders.always-show-folders'))->toBeTrue()
        ->and($this->commands->isChecked('folders.compare-structure'))->toBeFalse()
        ->and($filters->folders)->toBe(FolderDisplay::ALWAYS)
        ->and($filters->display)->toBe(DisplayFilter::DIFFERENCES);

    ($this->run)('only-files');
    expect(($this->shown)())->toBe(['src', 'big', 'gone', 'new']);

    ($this->run)('show-all');
    expect(new Sessions()->recent()[0]->settings->filters->folders)->toBe(FolderDisplay::FILES);
});

it('leaves no row selected that a filter hides', function () {
    ($this->run)('select-all');
    ($this->run)('show-same');

    expect(($this->names)())->toBe(['lib', 'src', 'same']);
});

it('takes unimportant differences as the same, and back', function () {
    $this->tree->record(($this->row)('same'), ContentResult::UNIMPORTANT_DIFFERENCES);
    expect(($this->row)('same')->status)->toBe(Status::DIFFERENT);

    ($this->run)('ignore-unimportant');
    expect(($this->row)('same')->status)->toBe(Status::SAME)
        ->and($this->commands->isChecked('folders.ignore-unimportant'))->toBeTrue()
        ->and(new Sessions()->recent()[0]->settings->comparison)->toEqual(new Settings(ignoreUnimportant: true));

    ($this->run)('ignore-unimportant');
    expect(($this->row)('same')->status)->toBe(Status::DIFFERENT);
});

it('opens and closes the selected folders', function () {
    expect(($this->can)('open-folder'))->toBeFalse()
        ->and(($this->can)('close-folder'))->toBeFalse();

    $this->selection->select(($this->row)('src'), Side::LEFT);
    expect(($this->can)('close-folder'))->toBeFalse();

    ($this->run)('open-folder');
    expect(($this->shown)())->toBe(['lib', 'src', 'a', 'b', 'big', 'gone', 'new', 'same'])
        ->and(($this->can)('open-folder'))->toBeFalse();

    ($this->run)('close-folder');
    expect(($this->shown)())->toHaveCount(6);
});

it('opens and closes the selected folders with everything beneath', function () {
    $this->selection->select(($this->row)('lib'));
    ($this->run)('open-subfolders');
    expect(array_slice(($this->shown)(), 0, 5))->toBe(['lib', 'deep', 'z', 'm', 'src']);

    $this->selection->toggle(($this->row)('lib/deep/z'));
    ($this->run)('close-subfolders');
    ($this->run)('open-folder');
    expect(array_slice(($this->shown)(), 0, 4))->toBe(['lib', 'deep', 'm', 'src'])
        ->and(($this->names)())->toBe(['lib']);
});

it('expands and collapses the whole tree', function () {
    ($this->run)('expand-all');
    expect(($this->shown)())->toHaveCount(11);

    ($this->run)('select-all');
    ($this->run)('collapse-all');
    expect(($this->shown)())->toHaveCount(6)
        ->and(($this->names)())->toHaveCount(6);
});

it('opens the selected row: a folder in place, a file in a new tab', function () {
    $this->selection->select(($this->row)('src'), Side::RIGHT);
    ($this->run)('open-row');
    expect(($this->row)('src')->isOpen)->toBeTrue();
    ($this->run)('open-row');
    expect(($this->row)('src')->isOpen)->toBeFalse();

    $this->selection->select(($this->row)('big'), Side::LEFT);
    ($this->run)('open-row');
    $opened = $this->workspace->active;
    expect($opened->kind())->toBe(TabKind::TEXT)
        ->and($this->workspace->rowOf($opened))->toBe(($this->row)('big'));

    $this->workspace->activate($this->tab);
    $this->selection->select(($this->row)('new'), Side::RIGHT);
    ($this->run)('open-row');
    expect($this->workspace->active->content->session->left)->toBe('/left/new')
        ->and($this->workspace->active->content->session->right)->toBe('/right/new')
        ->and($this->workspace->active->content->isNew(TextSide::LEFT))->toBeTrue();
});

it('compares two files selected in different rows with each other', function () {
    $this->selection->select(($this->row)('new'), Side::RIGHT);
    $this->selection->toggle(($this->row)('gone'), Side::LEFT);
    ($this->run)('open-row');
    $session = $this->workspace->active->content->session;
    expect([$session->left, $session->right])->toBe(['/left/gone', '/right/new']);

    $this->workspace->activate($this->tab);
    $this->selection->select(($this->row)('same'), Side::LEFT);
    $this->selection->toggle(($this->row)('big'), Side::LEFT);
    ($this->run)('open-row');
    $session = $this->workspace->active->content->session;
    expect([$session->left, $session->right])->toBe(['/left/big', '/left/same']);
});

it('opens nothing when the selection is not one row or two files', function () {
    expect(($this->can)('open-row'))->toBeFalse();

    foreach ([['src', 'big'], ['big', 'same', 'new'], ['big', 'same']] as $names) {
        $this->selection->clear();
        array_map(fn (string $name) => $this->selection->toggle(($this->row)($name)), $names);
        expect(($this->can)('open-row'))->toBeFalse();
    }
});

it('goes to the next and the previous difference, and says when there is none', function () {
    $at = fn () => $this->selection->current()?->name();
    ($this->run)('next-difference');
    expect($at())->toBe('src');

    // An open folder is passed over for the files in it.
    $this->tree->open(($this->row)('src'));
    ($this->run)('previous-difference');
    expect($at())->toBe('src')
        ->and($this->tab->content->notice)->toBe('There are no more differences above.');

    foreach (['b', 'big', 'gone', 'new'] as $name) {
        ($this->run)('next-difference');
        expect($at())->toBe($name)->and($this->tab->content->notice)->toBeNull();
    }

    ($this->run)('next-difference');
    expect($at())->toBe('new')
        ->and($this->tab->content->notice)->toBe('There are no more differences below.');

    ($this->run)('previous-difference');
    expect($at())->toBe('gone')->and($this->tab->content->notice)->toBeNull();
});

it('reads again all that was read, or only what is selected', function () {
    $this->folders->asked = [];
    ($this->run)('refresh');
    $this->folders->finish($this->tree);
    expect($this->folders->asked)->toBe(['/left', '/left/lib', '/left/lib/deep', '/left/src']);

    $this->folders->asked = [];
    $this->selection->select(($this->row)('lib'));
    ($this->run)('refresh-selection');
    $this->folders->finish($this->tree);
    expect($this->folders->asked)->toEqualCanonicalizing(['/left/lib', '/left/lib/deep']);
});

it('stops reading, and only while there is some', function () {
    expect(($this->can)('stop'))->toBeFalse();

    $this->tree->refresh();
    expect(($this->can)('stop'))->toBeTrue();

    ($this->run)('stop');
    expect($this->tree->isReading())->toBeFalse()
        ->and(($this->shown)())->toHaveCount(6);
});

it('compares contents when the selection holds a pair, or a folder that may hold one', function () {
    expect(($this->can)('compare-contents'))->toBeFalse();

    $can = function (string ...$names): bool {
        $this->selection->clear();
        array_map(fn (string $name) => $this->selection->toggle(($this->row)($name), Side::LEFT), $names);

        return ($this->can)('compare-contents');
    };
    expect($can('big'))->toBeTrue()
        ->and($can('src'))->toBeTrue()
        ->and($can('gone'))->toBeFalse()
        ->and($can('gone', 'new'))->toBeFalse()
        ->and($can('gone', 'same'))->toBeTrue();
});

it('asks how to compare contents, and stops the run', function () {
    $this->selection->selectAll();
    ($this->run)('compare-contents');
    expect($this->question->isAsking())->toBeTrue()
        ->and(($this->can)('stop'))->toBeFalse();

    $this->question->answer(new ContentAnswer(Method::BINARY));
    expect(($this->can)('stop'))->toBeTrue()
        ->and($this->pool->held())->not->toBe([]);

    ($this->run)('stop');
    $this->loop->turns();
    expect(($this->can)('stop'))->toBeFalse()
        ->and($this->tab->content->runs[0]->isOver())->toBeTrue();
});

it('has Compare Contents after the items that open, in the context menu and in Actions', function () {
    $menu = FolderCommands::contextMenu();
    $actions = array_column($this->commands->inGroup(Group::ACTIONS), 'id');

    expect($menu[1])->toEqual(['folders.open-row', FileCommands::openWith(), 'folders.compare-to'])
        ->and($menu[2][0])->toBe('folders.compare-contents')
        ->and($actions[array_search('folders.open-row', $actions, true) + 1])->toBe('folders.compare-contents')
        ->and($actions)->toContain('folders.stop')
        ->and($this->commands->title('folders.compare-contents'))->toBe('Compare Contents…');
});

it('lays the menu of a row out in its fixed order, with what cannot be done to this selection in its place', function () {
    ($this->run)('select-all-files');
    $title = fn (string $id) => $this->commands->title($id).($this->commands->isEnabled($id) ? '' : ' -');
    $titles = array_map(
        fn (array $section) => array_map(fn (string|Submenu $one) => $one instanceof Submenu ? [$one->title, ...array_map($title, $one->ids)] : $title($one), $section),
        FolderCommands::contextMenu($this->tab->content),
    );

    expect($titles)->toBe([
        ['Open -', ['Open With', 'Default Application', 'Other Application…', PHP_OS_FAMILY === 'Darwin' ? 'Show in Finder' : 'Show in Files'], 'Compare To… -'],
        [
            'Compare Contents…', 'Copy to Left', 'Copy to Right', 'Move to Left…', 'Move to Right…', 'Copy to Folder… -', 'Move to Folder… -',
            'Delete…', 'Rename…', 'Attributes…', 'Touch…', 'Exclude…', 'New Folder…', 'Copy Filename', 'Ignored',
            'Refresh Selection', 'File Compare Report…',
        ],
        [['Synchronize', 'Update Right…', 'Update Left…', 'Update Both…', 'Mirror to Right…', 'Mirror to Left…']],
    ]);
});

it('begins the menu of a row with the commands on folders only when a folder is selected', function () {
    ($this->run)('select-all');

    expect(FolderCommands::contextMenu($this->tab->content)[0])->toBe(['folders.open-folder', 'folders.close-folder', 'folders.open-subfolders', 'folders.close-subfolders'])
        ->and(FolderCommands::contextMenu($this->tab->content)[1][0])->toBe('folders.open-row');
});

it('swaps the two folders, keeping the settings and the name', function () {
    $this->workspace->changeSession($this->tab, $this->tab->content->session->with(name: 'Mine'));
    ($this->run)('show-differences');
    ($this->run)('swap-sides');
    $session = $this->tab->content->session;

    expect([$session->left, $session->right, $session->name])->toBe(['/right', '/left', 'Mine'])
        ->and($session->settings->filters->display)->toBe(DisplayFilter::DIFFERENCES)
        ->and($this->tab->content->tree)->toBeNull();
});

it('says that the tab changed each time', function (string $command) {
    $this->selection->select(($this->row)('src'));
    $told = [];
    $this->workspace->onChange(function (Change $change) use (&$told) {
        $told[] = $change;
    });
    ($this->run)($command);

    expect($told)->not->toBeEmpty();
})->with(['select-all', 'open-folder', 'expand-all', 'show-same', 'next-difference', 'refresh', 'ignore-unimportant', 'swap-sides']);

it('leaves the keys of a path that is being typed to that field', function () {
    $this->commands->run('folders.select-all');
    expect($this->commands->replacing('standard.select-all')->id)->toBe('folders.select-all')
        ->and($this->commands->isEnabled('folders.delete'))->toBeTrue();

    $this->tab->content->hasKeyboard = false;
    expect($this->commands->replacing('standard.select-all'))->toBeNull()
        ->and($this->commands->isEnabled('folders.delete'))->toBeFalse();
});

it('limits the selection to the left side', function () {
    $this->selection->select(($this->row)('big'));
    ($this->run)('select-left');

    expect($this->selection->has(($this->row)('big'), Side::LEFT))->toBeTrue()
        ->and($this->selection->has(($this->row)('big'), Side::RIGHT))->toBeFalse();
});
