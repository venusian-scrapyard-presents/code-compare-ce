<?php

use App\Commands\AppCommands;
use App\Commands\FolderCommands;
use App\Commands\Group;
use App\Commands\Registry;
use App\Commands\TabCommands;
use App\Folders\Contents\Method;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Workspace\ContentAnswer;
use App\Workspace\FilesInHand;
use App\Workspace\FolderBrowser;
use App\Workspace\Home;
use App\Workspace\Leaving;
use App\Workspace\SavedRows;
use App\Workspace\TextSaver;
use App\Workspace\UnsavedText;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TransferApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->it = new TransferApp;
    $this->folders = $this->it->folders;
    $this->workspace = $this->it->workspace;
    $this->questions = new AnsweredQuestions;
    $saver = new TextSaver($this->workspace, $this->questions, new SavedRows($this->workspace));
    $this->leaving = new Leaving($this->workspace, $this->questions, new UnsavedText($this->workspace, $this->questions, $saver), new FilesInHand($this->it->transfers, $this->it->deletions));
    $this->went = 0;
    $this->commands = new Registry($this->workspace)->add(
        ...FolderCommands::all($this->it->contents, $this->it->transfers, $this->it->deletions),
        ...TabCommands::all($this->leaving),
        ...AppCommands::all($this->leaving, function (): void {
            $this->went++;
        }),
    );

    $this->folders->write('left/both.txt', 'one');
    $this->folders->write('right/both.txt', 'two');
    $this->folders->write('left/mine.txt', 'one');
    $this->folders->write('right/theirs.txt', 'one');
    $this->it->open();
    $this->can = fn () => array_values(array_filter(
        ['copy-left', 'copy-right', 'move-left', 'move-right'],
        fn (string $command) => $this->commands->isEnabled("folders.{$command}"),
    ));

    // The commands of the context menu that copy or move.
    $this->offered = fn () => array_values(array_filter(
        array_filter(array_merge(...FolderCommands::contextMenu($this->it->comparison())), is_string(...)),
        fn (string $id) => preg_match('/^folders\.(copy|move)-(left|right)$/', $id) === 1,
    ));

    // Copying to the right that a test lets go on, with two items.
    $this->beginCopying = function (Action $action = Action::COPY): void {
        $this->it->select(Side::LEFT, 'both.txt', 'mine.txt');
        $this->it->workers->holds = true;
        $this->it->begin($action, Side::RIGHT);
        $this->it->settle();
    };
});

afterEach(function () {
    $this->it->remove();
    StoredApp::end($this);
});

it('offers and does nothing towards a side that has no folder yet', function () {
    $tab = $this->it->openLeftAlone();
    $this->it->select(Side::LEFT, 'mine.txt');
    $this->it->workspace->touch($tab);

    // What is there shows as only there, and can be deleted, but has nowhere to go.
    expect($this->it->row('mine.txt')->entry(Side::RIGHT))->toBeNull()
        ->and(($this->can)())->toBe([])
        ->and(($this->offered)())->toBe([])
        ->and($this->commands->isEnabled('folders.delete'))->toBeTrue();

    $this->it->transfers->ask($tab, Action::COPY, Side::RIGHT);
    $this->it->settle();

    expect($this->it->question->asked)->toBe([])
        ->and($tab->content->notice)->toBe('Nothing can be copied or moved to the right side: it has no folder yet.')
        ->and($tab->content->isRunning())->toBeFalse()
        ->and(is_file($this->folders->at('left').'/mine.txt'))->toBeTrue();
});

it('goes away from the side the selection is on, to both with both, and nowhere from nothing', function (?Side $side, array $rows, array $can) {
    $selection = $this->it->comparison()->selection;
    array_map(fn (string $name) => $selection->toggle($this->it->row($name), $side), $rows);

    expect(($this->can)())->toBe($can)
        ->and(($this->offered)())->toBe(array_map(fn (string $command) => "folders.{$command}", $can));
})->with([
    'left' => [Side::LEFT, ['both.txt'], ['copy-right', 'move-right']],
    'right' => [Side::RIGHT, ['both.txt', 'theirs.txt'], ['copy-left', 'move-left']],
    'both' => [null, ['both.txt'], ['copy-left', 'copy-right', 'move-left', 'move-right']],
    'both, of what one side has' => [null, ['mine.txt'], ['copy-right', 'move-right']],
    'the empty side' => [Side::RIGHT, ['mine.txt'], []],
    'nothing' => [null, [], []],
]);

it('is called what it does, and comes after Compare Contents in both menus', function () {
    $menu = array_merge(...FolderCommands::contextMenu());
    $actions = array_column($this->commands->inGroup(Group::ACTIONS), 'id');
    $ids = ['folders.copy-left', 'folders.copy-right', 'folders.move-left', 'folders.move-right'];

    foreach ([$menu, $actions] as $all) {
        expect(array_slice($all, array_search('folders.compare-contents', $all, true) + 1, 4))->toBe($ids);
    }

    expect(array_map($this->commands->title(...), $ids))->toBe(['Copy to Left', 'Copy to Right', 'Move to Left…', 'Move to Right…']);
});

it('asks for the direction and the action of the command', function (string $command, Action $action, Side $to) {
    $this->it->comparison()->selection->select($this->it->row('both.txt'));
    $this->commands->run("folders.{$command}");

    expect([$this->it->question->asked[0]->action, $this->it->question->asked[0]->to])->toBe([$action, $to]);
})->with([
    ['copy-left', Action::COPY, Side::LEFT],
    ['copy-right', Action::COPY, Side::RIGHT],
    ['move-left', Action::MOVE, Side::LEFT],
    ['move-right', Action::MOVE, Side::RIGHT],
]);

it('is disabled while files are copied, as is everything that would be in the way', function () {
    ($this->beginCopying)();
    $enabled = fn () => array_map(fn (string $id) => $this->commands->isEnabled("folders.{$id}"), ['compare-contents', 'swap-sides', 'stop']);
    expect(($this->can)())->toBe([])
        ->and($enabled())->toBe([false, false, true]);

    $this->it->workers->release();
    $this->it->settle();
    expect(($this->can)())->toBe(['copy-right', 'move-right'])
        ->and($enabled())->toBe([true, true, false]);
});

it('is disabled while contents are compared', function () {
    $this->it->comparison()->selection->selectAll();
    $this->it->workers->holds = true;
    $this->it->contents->start($this->workspace->active, new ContentAnswer(Method::BINARY));

    expect(($this->can)())->toBe([]);
});

it('keeps the two folders while files are copied', function () {
    ($this->beginCopying)();
    $before = $this->it->comparison();
    new FolderBrowser($this->workspace, $this->workspace->active)->compare(Side::RIGHT, $this->folders->at('left'));

    expect($this->it->comparison())->toBe($before)
        ->and($before->notice)->toBe('Files are being copied or moved between these folders. Wait for that to end, or stop it first.');
});

it('asks before closing, going home or quitting stops it', function (string $command) {
    ($this->beginCopying)();
    $tab = $this->workspace->active;
    $folders = $this->it->comparison();
    $left = fn (): bool => $this->went === 1 || $tab->content instanceof Home || is_null($this->workspace->tab($tab->id));
    expect($this->leaving->hasToAsk($this->workspace->tabs))->toBeTrue();

    $this->workspace->newTab();
    $this->workspace->activate($tab);
    $this->questions->answers = ['Cancel'];
    $this->commands->run($command);
    expect($this->questions->asked)->toBe(['Stop copying?'])
        ->and($this->questions->questions[0]->detail)->toContain('with 2 items to go')->toContain('stays copied')
        ->and($left())->toBeFalse()
        ->and($folders->transfers())->toBeTrue();

    $this->questions->answers = ['Stop'];
    $this->commands->run($command);
    $this->it->workers->release();
    $this->it->settle();
    expect($left())->toBeTrue();
})->with(['tabs.close', 'tabs.home', 'app.quit']);

it('quits only when the files that are being copied are finished', function () {
    ($this->beginCopying)();
    $this->questions->answers = ['Stop'];
    $this->commands->run('app.quit');
    $this->it->workers->release(1);
    $this->it->settle();
    expect($this->went)->toBe(0);

    $this->it->workers->release();
    $this->it->settle();
    expect($this->went)->toBe(1)
        ->and(file_get_contents($this->folders->at('right/both.txt')))->toBe('one')
        ->and(file_get_contents($this->folders->at('right/mine.txt')))->toBe('one');
});

it('finishes the files of a tab that was closed before it quits, and asks nothing about them', function () {
    ($this->beginCopying)();
    $this->questions->answers = ['Stop'];
    $this->commands->run('tabs.close');
    expect($this->leaving->hasToAsk($this->workspace->tabs))->toBeFalse()
        ->and($this->leaving->holdsTheApp())->toBeTrue();

    $this->commands->run('app.quit');
    $this->it->settle();
    expect($this->went)->toBe(0)->and($this->questions->asked)->toHaveCount(1);

    $this->it->workers->release();
    $this->it->settle();
    expect($this->went)->toBe(1)->and($this->leaving->holdsTheApp())->toBeFalse();
});

it('begins no other file once the app is to quit', function () {
    $names = array_map(fn (int $number) => "file{$number}.txt", range(1, 6));
    array_map(fn (string $name) => $this->folders->write("left/{$name}", 'one'), $names);
    $this->it->open();
    $this->it->select(Side::LEFT, ...$names);
    $this->it->workers->holds = true;
    $this->it->begin(Action::COPY, Side::RIGHT);
    $this->it->settle();

    $this->questions->answers = ['Stop'];
    $this->commands->run('app.quit');
    $this->it->workers->release();
    $this->it->settle();
    $copied = array_filter($names, fn (string $name) => file_exists($this->folders->at("right/{$name}")));
    expect($this->went)->toBe(1)->and($copied)->toHaveCount(4);
});

it('quits at once when no file is being changed', function () {
    $this->commands->run('app.quit');

    expect($this->went)->toBe(1);
});

it('quits when a worker breaks off with its file', function () {
    ($this->beginCopying)();
    $this->questions->answers = ['Stop'];
    $this->commands->run('app.quit');
    $this->it->workers->isBroken = true;
    $this->it->workers->release();
    $this->it->settle();

    expect($this->went)->toBe(1)->and(file_get_contents($this->folders->at('right/both.txt')))->toBe('two');
});

it('waits for a deletion too, and for one that is begun while it waits', function () {
    $waiting = new FilesInHand($this->it->deletions, $this->it->transfers);
    ($this->beginCopying)();
    $waiting->finish(function (): void {
        $this->went++;
    });
    $this->it->workers->holds = false;
    $this->it->open();
    $this->it->workers->holds = true;
    $this->it->select(Side::RIGHT, 'theirs.txt');
    $this->it->deletions->ask($this->workspace->active);
    $this->it->settle();
    $this->it->deleteQuestion->agree(false);
    $this->it->settle();
    $this->it->workers->release(2);
    $this->it->settle();
    expect($this->went)->toBe(0);

    $this->it->workers->release();
    $this->it->settle();
    expect($this->went)->toBe(1);
});

it('names moving in the question', function () {
    ($this->beginCopying)(Action::MOVE);
    $this->questions->answers = ['Cancel'];
    $this->commands->run('tabs.home');

    expect($this->questions->asked)->toBe(['Stop moving?'])
        ->and($this->questions->questions[0]->detail)->toContain('is still moving files')->toContain('stays moved');
});
