<?php

use App\Commands\Registry;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Transfers\Action;
use App\Sessions\Session;
use App\Workspace\FolderReader;
use App\Workspace\TransferCounter;
use App\Workspace\TransferQuestion;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\AnsweredTransferQuestion;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TwoFolders;

/*
 * Copying and moving from the command to the rows, on real files and the app's own workers, with the views
 * as they describe themselves and no window.
 */

beforeEach(function () {
    $this->question = $question = new AnsweredTransferQuestion;
    $this->app = StoredApp::boot(fn ($app) => $app->registerSingleton(TransferQuestion::class, fn () => $question));
    $this->workspace = $this->app->make(Workspace::class);
    $this->loop = $this->app->get('event-loop');
    $this->folders = new TwoFolders;
    $this->folders->write('left/src/deep/new.txt', 'new');
    $this->folders->write('left/src/changed.txt', 'left', 1000);
    $this->folders->write('right/src/changed.txt', 'right', 9000);
    $this->folders->write('left/other.txt', 'other');

    $this->until = function (Closure $condition): void {
        $giveUp = $this->loop->at(60, fn () => throw new RuntimeException('It did not come to that.'));
        $this->loop->until($condition);
        $giveUp->cancel();
    };
    $this->tab = $this->workspace->start(Session::folders($this->folders->at('left'), $this->folders->at('right')));
    $this->app->make(FolderReader::class)->follow($this->tab);
    ($this->until)(fn () => ! $this->tab->content->tree->isReading());
    $this->row = fn (string $name) => MemoryFolders::row($this->tab->content->tree, $name);
    $this->run = function (string $command): void {
        $this->app['signals']->dispatch(new MenuItemClicked('main', "folders.{$command}"));
        ($this->until)(fn () => ! is_null(array_last($this->question->asked)->plan()));
    };
    $this->view = function (string $name, array $props): object {
        $class = $this->app->make(Sharp::class)->view("components.{$name}");

        return new $class()->assign($props);
    };
    $this->elements = function (Element $in): array {
        $found = [];

        foreach (array_filter($in->children()) as $child) {
            $found = [...$found, ...(is_null($child->named()) ? [] : [$child->named() => $child]), ...($this->elements)($child)];
        }

        return $found;
    };
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    $this->folders->remove();
    StoredApp::end($this);
});

it('copies and then moves with the app\'s own workers, from the menu to the result line', function () {
    $selection = $this->tab->content->selection;
    $selection->select(($this->row)('src'), Side::LEFT);
    ($this->run)('copy-right');
    $this->question->agree();
    $view = ($this->view)('folder-view', ['tab' => $this->tab]);
    expect(array_keys(($this->elements)($view->render())))->toContain('run-0', 'bar', 'line', 'remaining', 'stop');

    $run = $this->tab->content->runs[0];
    ($this->until)(fn () => $run->isOver() && ($this->row)('src/deep/new.txt')?->status === Status::SAME);

    expect($run->line())->toStartWith('Successfully copied 4 items. Completed in ')
        ->and(array_keys(($this->elements)($view->render())))->toContain('run-0', 'line')->not->toContain('bar', 'stop', 'errors')
        ->and($this->folders->contents('right'))->toBe(['src/' => '/', 'src/changed.txt' => 'left', 'src/deep/' => '/', 'src/deep/new.txt' => 'new'])
        ->and(($this->row)('src/changed.txt')->status)->toBe(Status::SAME);

    $selection->select(($this->row)('src'), Side::RIGHT);
    ($this->run)('move-left');
    $this->question->agree();
    $run = $this->tab->content->runs[0];
    ($this->until)(fn () => $run->isOver() && ($this->row)('src')->pair->onlySide() === Side::LEFT);

    expect($run->line())->toStartWith('Successfully moved 4 items. ')
        ->and($this->folders->contents('right'))->toBe([])
        ->and($this->folders->contents('left'))->toHaveCount(5);
});

it('runs no command of the menu bar while it asks', function () {
    $this->tab->content->selection->select(($this->row)('src'), Side::LEFT);
    ($this->run)('copy-right');
    $this->app['signals']->dispatch(new MenuItemClicked('main', 'tabs.new'));
    expect($this->workspace->tabs)->toHaveCount(1);

    $this->question->cancel();
    $this->app['signals']->dispatch(new MenuItemClicked('main', 'tabs.new'));
    expect($this->workspace->tabs)->toHaveCount(2)
        ->and($this->folders->contents('right'))->toHaveCount(2);
});

it('says in the dialog what will happen, with a warning for newer files', function () {
    $this->tab->content->selection->select(($this->row)('src'), Side::LEFT);
    $counter = new TransferCounter($this->workspace, $this->tab, $this->loop, Action::COPY, Side::RIGHT);
    $dialog = ($this->view)('transfer-files', ['counter' => $counter]);
    $counter->start();
    expect([$dialog->title(), $dialog->amount(), $dialog->canStart()])->toBe(['Copy to Right', 'Counting…', false])
        ->and([$dialog->folder(Side::LEFT), $dialog->folder(Side::RIGHT)])->toBe([$this->folders->at('left'), $this->folders->at('right')]);

    ($this->until)(fn () => ! $counter->isCounting());
    expect([$dialog->amount(), $dialog->replaced(), $dialog->newer(), $dialog->canStart()])->toBe([
        '2 file(s), 2 folder(s), 0.01 KB', '1 file on the right will be replaced.', 'Warning: it is newer than the file that takes its place.', true,
    ])->and(array_keys(($this->elements)($dialog->render())))->toContain('newer', 'cancel', 'start')->not->toContain('moving', 'include-hidden');
    $counter->stop();
});

it('says that a move takes the files away, and lets Return cancel it', function () {
    $this->tab->content->selection->select(($this->row)('other.txt'), Side::LEFT);
    $dialog = fn (Action $action): object => ($this->view)('transfer-files', [
        'counter' => new TransferCounter($this->workspace, $this->tab, $this->loop, $action, Side::RIGHT),
    ]);
    $names = fn (object $dialog): array => array_keys(($this->elements)($dialog->render()));

    expect($dialog(Action::MOVE)->roles())->toBe(['cancel' => ButtonRole::DEFAULT_CANCEL, 'start' => ButtonRole::NORMAL])
        ->and($names($dialog(Action::MOVE)))->toContain('moving')
        ->and($dialog(Action::COPY)->roles())->toBe(['cancel' => ButtonRole::CANCEL, 'start' => ButtonRole::DEFAULT])
        ->and($names($dialog(Action::COPY)))->not->toContain('moving');
});

it('offers what is hidden only when something is', function () {
    $this->folders->write('left/src/.DS_Store', 'x');
    $this->tab->content->selection->select(($this->row)('src'), Side::LEFT);
    $counter = new TransferCounter($this->workspace, $this->tab, $this->loop, Action::COPY, Side::RIGHT);
    $dialog = ($this->view)('transfer-files', ['counter' => $counter]);
    $counter->start();
    ($this->until)(fn () => ! $counter->isCounting());
    expect(array_keys(($this->elements)($dialog->render())))->toContain('include-hidden');

    $dialog->includeHiddenItems(true);
    ($this->until)(fn () => ! $counter->isCounting());
    expect($dialog->amount())->toStartWith('3 file(s), ')
        ->and($this->app->make(Registry::class)->isEnabled('folders.copy-right'))->toBeTrue();
    $counter->stop();
});
