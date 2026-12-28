<?php

use App\Commands\Registry;
use App\Folders\DisplayFilter;
use App\Folders\Side;
use App\Sessions\Session;
use App\Workspace\DeleteQuestion;
use App\Workspace\DeletionCounter;
use App\Workspace\FolderBrowser;
use App\Workspace\FolderReader;
use App\Workspace\Trash;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\AnsweredDeleteQuestion;
use Tests\Fixtures\FolderTrash;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TwoFolders;

/*
 * Deleting from the command to the rows, on real files and the app's own workers, with the views as they
 * describe themselves and no window. A folder of the test stands in for the system's trash.
 */

beforeEach(function () {
    $this->folders = new TwoFolders;
    $this->question = $question = new AnsweredDeleteQuestion;
    $this->trash = $trash = new FolderTrash($this->folders->folder('trash'));
    $this->app = StoredApp::boot(function ($app) use ($question, $trash): void {
        $app->registerSingleton(DeleteQuestion::class, fn () => $question);
        $app->registerSingleton(Trash::class, fn () => $trash);
    });
    $this->workspace = $this->app->make(Workspace::class);
    $this->loop = $this->app->get('event-loop');
    $this->folders->write('left/src/deep/new.txt', 'new');
    $this->folders->write('left/src/same.txt', 'same');
    $this->folders->write('right/src/same.txt', 'same');
    $this->folders->write('left/other.txt', 'other');
    $this->folders->write('right/other.txt', 'other');

    $this->until = function (Closure $condition): void {
        $giveUp = $this->loop->at(60, fn () => throw new RuntimeException('It did not come to that.'));
        $this->loop->until($condition);
        $giveUp->cancel();
    };
    $this->tab = $this->workspace->start(Session::folders($this->folders->at('left'), $this->folders->at('right')));
    $this->app->make(FolderReader::class)->follow($this->tab);
    ($this->until)(fn () => ! $this->tab->content->tree->isReading());
    $this->row = fn (string $name) => MemoryFolders::row($this->tab->content->tree, $name);
    $this->run = function (): void {
        $this->app['signals']->dispatch(new MenuItemClicked('main', 'folders.delete'));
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
    $this->dialog = function (array $props = []): object {
        $this->counter = new DeletionCounter($this->workspace, $this->tab, $this->loop);

        return ($this->view)('delete-files', ['counter' => $this->counter, 'hasTrash' => true, 'toTrash' => true, ...$props]);
    };
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    $this->folders->remove();
    StoredApp::end($this);
});

it('deletes for good with the app\'s own workers, from the menu to the result line', function () {
    $this->tab->content->selection->select(($this->row)('src'), Side::LEFT);
    $this->tab->content->selection->toggle(($this->row)('other.txt'), Side::RIGHT);
    ($this->run)();
    expect(array_last($this->question->asked)->offered)->toBe([Side::LEFT, Side::RIGHT]);

    $this->question->agree(toTrash: false);
    $view = ($this->view)('folder-view', ['tab' => $this->tab]);
    expect(array_keys(($this->elements)($view->render())))->toContain('run-0', 'bar', 'line', 'remaining', 'stop');

    $run = $this->tab->content->runs[0];
    ($this->until)(fn () => $run->isOver() && is_null(($this->row)('src')?->entry(Side::LEFT)) && is_null(($this->row)('other.txt')->entry(Side::RIGHT)));

    expect($run->line())->toStartWith('Successfully deleted 5 items. Completed in ')
        ->and(array_keys(($this->elements)($view->render())))->toContain('run-0', 'line')->not->toContain('bar', 'stop', 'errors')
        ->and($this->folders->contents('left'))->toBe(['other.txt' => 'other'])
        ->and($this->folders->contents('right'))->toBe(['src/' => '/', 'src/same.txt' => 'same'])
        ->and($this->folders->contents('trash'))->toBe([]);
});

it('moves to the trash from the menu, and the rows follow', function () {
    $this->tab->content->selection->select(($this->row)('other.txt'), Side::LEFT);
    ($this->run)();
    $this->question->agree();
    $run = $this->tab->content->runs[0];
    ($this->until)(fn () => $run->isOver() && is_null(($this->row)('other.txt')->entry(Side::LEFT)));

    expect($run->line())->toStartWith('Successfully moved 1 item to the Trash. ')
        ->and($this->folders->contents('trash'))->toBe(['1-other.txt' => 'other'])
        ->and($this->folders->contents('right'))->toHaveKey('other.txt');
});

it('can be chosen only when something that is there is selected, and runs no other command while it asks', function () {
    $commands = $this->app->make(Registry::class);
    expect($commands->isEnabled('folders.delete'))->toBeFalse();

    // The row has nothing on the right, so nothing there can be deleted.
    $this->tab->content->selection->select(($this->row)('src'), Side::LEFT);
    new FolderBrowser($this->workspace, $this->tab)->toggle(($this->row)('src'));
    ($this->until)(fn () => ! $this->tab->content->tree->isReading());
    $this->tab->content->selection->select(($this->row)('src/deep'), Side::RIGHT);
    expect($commands->isEnabled('folders.delete'))->toBeFalse();

    $this->tab->content->selection->select(($this->row)('src/deep'), Side::LEFT);
    expect($commands->isEnabled('folders.delete'))->toBeTrue()
        ->and($commands->title('folders.delete'))->toBe('Delete…');

    ($this->run)();
    $this->app['signals']->dispatch(new MenuItemClicked('main', 'tabs.new'));
    expect($this->workspace->tabs)->toHaveCount(1);

    $this->question->cancel();
    expect($this->folders->contents('left'))->toHaveCount(5);
});

it('says in the dialog what goes on each side, and lets a side be left out', function () {
    $this->tab->content->selection->selectAll();
    $dialog = ($this->dialog)();
    $this->counter->start();
    expect([$dialog->amount(Side::LEFT), $dialog->canStart()])->toBe(['counting…', false])
        ->and([$dialog->folder(Side::LEFT), $dialog->folder(Side::RIGHT)])->toBe([$this->folders->at('left'), $this->folders->at('right')]);

    ($this->until)(fn () => ! $this->counter->isCounting());
    expect([$dialog->amount(Side::LEFT), $dialog->amount(Side::RIGHT), $dialog->canStart()])->toBe([
        '3 file(s), 2 folder(s), 0.01 KB', '2 file(s), 1 folder(s), 0.01 KB', true,
    ])->and(array_keys(($this->elements)($dialog->render())))->toContain('left', 'right', 'to-trash', 'cancel', 'start')->not->toContain('for-good', 'include-hidden');

    $dialog->choose(Side::LEFT, false);
    ($this->until)(fn () => ! $this->counter->isCounting());
    expect([$dialog->isChosen(Side::LEFT), $dialog->amount(Side::LEFT), $dialog->canStart()])->toBe([false, 'nothing is deleted here', true]);

    $dialog->choose(Side::RIGHT, false);
    ($this->until)(fn () => ! $this->counter->isCounting());
    expect($dialog->canStart())->toBeFalse();
    $this->counter->stop();
});

it('lets Return move to the trash, and has it press Cancel when the files would be gone for good', function () {
    $this->tab->content->selection->select(($this->row)('other.txt'), Side::LEFT);
    $names = fn (object $dialog): array => array_keys(($this->elements)($dialog->render()));
    $toTrash = ($this->dialog)();
    $forGood = ($this->dialog)(['toTrash' => false]);
    $withoutTrash = ($this->dialog)(['hasTrash' => false, 'toTrash' => false]);

    expect($toTrash->roles())->toBe(['cancel' => ButtonRole::CANCEL, 'start' => ButtonRole::DEFAULT])
        ->and($names($toTrash))->toContain('to-trash', 'left')->not->toContain('for-good', 'right')
        ->and($forGood->roles())->toBe(['cancel' => ButtonRole::DEFAULT_CANCEL, 'start' => ButtonRole::NORMAL])
        ->and($names($forGood))->toContain('to-trash', 'for-good')
        ->and($names($withoutTrash))->toContain('for-good')->not->toContain('to-trash');

    $toTrash->useTrash(false);
    expect($toTrash->roles()['start'])->toBe(ButtonRole::NORMAL);
});

it('offers what is hidden only when something is', function () {
    $browser = new FolderBrowser($this->workspace, $this->tab);
    $browser->filter(display: DisplayFilter::DIFFERENCES);
    $this->tab->content->selection->select(($this->row)('src'), Side::LEFT);
    $dialog = ($this->dialog)();
    $this->counter->start();
    ($this->until)(fn () => ! $this->counter->isCounting());
    expect(array_keys(($this->elements)($dialog->render())))->toContain('include-hidden')
        ->and($dialog->amount(Side::LEFT))->toStartWith('1 file(s), 1 folder(s), ');

    $dialog->includeHiddenItems(true);
    ($this->until)(fn () => ! $this->counter->isCounting());
    expect($dialog->amount(Side::LEFT))->toStartWith('2 file(s), 2 folder(s), ');
    $this->counter->stop();
});
