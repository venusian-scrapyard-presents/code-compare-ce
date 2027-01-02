<?php

use App\Folders\Contents\Method;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Gigs\ReadFolder;
use App\Sessions\Session;
use App\Workspace\ContentAnswer;
use App\Workspace\DeletionCounter;
use App\Workspace\FolderReader;
use App\Workspace\SelectionCounter;
use App\Workspace\TransferCounter;
use App\Workspace\Workspace;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\ClockedLoop;
use Tests\Fixtures\ListingPool;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StandInWindow;
use Tests\Fixtures\StoredApp;

/*
 * The three dialogs of the folder comparison, from when they are shown to what they answer.
 */

beforeEach(function () {
    $this->loop = ClockedLoop::make();
    $this->app = StoredApp::boot(fn ($app) => $app->registerInstance('event-loop', $this->loop));
    $this->app['config']->set('logging.default', 'null');
    $this->workspace = $this->app->make(Workspace::class);
    $this->window = new StandInWindow;
    $this->tab = $this->workspace->start(Session::folders('/left', '/right'));

    // The folders are read again before anything is planned, so there is someone who reads them.
    $pool = new ListingPool($this->loop, new MemoryFolders(['a' => '1', 'b' => '1'], ['a' => '2']));
    $this->reader = new FolderReader($this->workspace, $pool, $this->loop, fn (string $path, Settings $settings) => new ReadFolder($path, $settings), tellEvery: 0.0);
    $this->reader->follow($this->tab);
    $this->loop->turns(6);
    $this->tab->content->selection->selectAll();
    $this->dialog = function (string $name, array $props): object {
        $view = new ($this->app->make(Sharp::class)->view("components.{$name}"))()->assign($props);
        $this->answers = $this->window->holdInDialog($view, $this->app);

        return $view;
    };
});

afterEach(fn () => StoredApp::end($this));

it('answers with the plan to copy, and not before there is one', function () {
    $counter = new TransferCounter($this->workspace, $this->tab, $this->loop, Action::COPY, Side::RIGHT);
    $dialog = ($this->dialog)('transfer-files', ['counter' => $counter]);
    $dialog->start();
    expect($this->answers)->toHaveCount(0);

    $counter->start();
    $this->loop->turns(12);
    expect($this->window->renders)->toBeGreaterThan(0);

    $dialog->start();
    expect($this->answers)->toHaveCount(1)
        ->and($this->answers[0]->cancelled)->toBeFalse()
        ->and($this->answers[0]->answer)->toBe($counter->plan());
});

it('answers with the plan to delete and where it goes', function (bool $toTrash) {
    $counter = new DeletionCounter($this->workspace, $this->tab, $this->loop);
    $dialog = ($this->dialog)('delete-files', ['counter' => $counter, 'hasTrash' => true, 'toTrash' => true]);
    $dialog->start();
    expect($this->answers)->toHaveCount(0);

    $counter->start();
    $this->loop->turns(12);
    $dialog->useTrash($toTrash);
    $dialog->start();
    expect($this->answers[0]->answer)->toBe([$counter->plan(), $toTrash]);
})->with(['the trash' => true, 'for good' => false]);

it('answers with how to compare and whether hidden files are compared too', function () {
    $counter = new SelectionCounter($this->workspace, $this->tab, $this->loop);
    $dialog = ($this->dialog)('compare-contents', ['counter' => $counter, 'method' => Method::RULES]);
    $dialog->choose(array_search(Method::BINARY, Method::cases(), true));
    $dialog->includeHiddenItems(true);
    $dialog->start();

    expect($this->answers[0]->answer)->toEqual(new ContentAnswer(Method::BINARY, true));
});

it('draws its picture of two panes', function () {
    $counter = new SelectionCounter($this->workspace, $this->tab, $this->loop);
    $dialog = ($this->dialog)('compare-contents', ['counter' => $counter, 'method' => Method::RULES]);
    $this->window->putOnCanvas($dialog->figure()->surface, 'compare-contents-figure', 88, 48);
    $dialog->drawFigure();
    $this->loop->turns();

    expect($this->window->frame('compare-contents-figure'))->toContain('fill-rect 60 0 28 48');
});

it('answers that it was cancelled, and nothing else after that', function (string $name) {
    $counter = $name === 'transfer-files'
        ? new TransferCounter($this->workspace, $this->tab, $this->loop, Action::MOVE, Side::RIGHT)
        : new DeletionCounter($this->workspace, $this->tab, $this->loop);
    $dialog = ($this->dialog)($name, ['counter' => $counter]);
    $counter->start();
    $this->loop->turns(12);
    $dialog->cancel();
    $dialog->start();

    expect($this->answers)->toHaveCount(1)->and($this->answers[0]->cancelled)->toBeTrue();
})->with(['transfer-files', 'delete-files']);
