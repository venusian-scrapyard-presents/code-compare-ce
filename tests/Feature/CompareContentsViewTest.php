<?php

use App\Commands\Registry;
use App\Folders\Contents\Method;
use App\Folders\Side;
use App\Folders\Status;
use App\Sessions\Session;
use App\Workspace\ContentAnswer;
use App\Workspace\ContentCompare;
use App\Workspace\ContentQuestion;
use App\Workspace\FolderReader;
use App\Workspace\SelectionCounter;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\Mail\Menus\MenuItemClicked;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\AnsweredContentQuestion;
use Tests\Fixtures\FolderFixture;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StoredApp;

/*
 * Compare Contents from the command to the rows, on real files and the app's own workers, with the views
 * as they describe themselves and no window.
 */

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = $this->app->make(Workspace::class);
    $this->loop = $this->app->get('event-loop');
    $this->made = new FolderFixture;

    foreach (['same', 'differs'] as $name) {
        file_put_contents($this->made->file("left/project/src/{$name}.txt"), "one\ntwo\n");
        file_put_contents($this->made->file("right/project/src/{$name}.txt"), $name === 'same' ? "one\ntwo\n" : "one\nTWO\n");
        array_map(fn (string $side) => touch($this->made->at("{$side}/project/src/{$name}.txt"), 1000), ['left', 'right']);
    }

    $this->tab = $this->workspace->start(Session::folders($this->made->at('left/project'), $this->made->at('right/project')));
    $this->app->make(FolderReader::class)->follow($this->tab);
    $this->until = function (Closure $condition): void {
        $giveUp = $this->loop->at(60, fn () => throw new RuntimeException('It did not come to that.'));
        $this->loop->until($condition);
        $giveUp->cancel();
    };
    ($this->until)(fn () => ! $this->tab->content->tree->isReading());
    $this->tab->content->selection->selectAll();
    $this->view = function (string $name, array $props): object {
        $class = $this->app->make(Sharp::class)->view("components.{$name}");

        return new $class()->assign($props);
    };
    $this->names = function (Element $in): array {
        $names = [];

        foreach (array_filter($in->children()) as $child) {
            $names = [...$names, ...array_filter([$child->named()]), ...($this->names)($child)];
        }

        return $names;
    };
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    $this->made->remove();
    StoredApp::end($this);
});

it('runs no command of the menu bar while the dialog is open', function () {
    $question = new AnsweredContentQuestion;
    $this->app->registerSingleton(ContentQuestion::class, fn () => $question);
    $question->ask(new SelectionCounter($this->workspace, $this->tab, $this->loop), Method::RULES, fn () => null);
    $this->app['signals']->dispatch(new MenuItemClicked('main', 'tabs.new'));
    expect($this->workspace->tabs)->toHaveCount(1);

    $question->answer(null);
    $this->app['signals']->dispatch(new MenuItemClicked('main', 'tabs.new'));
    expect($this->workspace->tabs)->toHaveCount(2);
});

it('goes from the answer to the rows and the result line', function () {
    $this->app->make(ContentCompare::class)->start($this->tab, new ContentAnswer(Method::RULES));
    $view = ($this->view)('folder-view', ['tab' => $this->tab]);
    expect(($this->names)($view->render()))->toContain('run-0', 'bar', 'line', 'remaining', 'stop')
        ->and($this->app->make(Registry::class)->isEnabled('folders.stop'))->toBeTrue();

    $run = $this->tab->content->runs[0];
    ($this->until)(fn () => $run->isOver());
    $row = fn (string $name) => MemoryFolders::row($this->tab->content->tree, $name);

    expect($run->line())->toStartWith('Successfully compared 2 items. Completed in ')
        ->and([$row('src/same.txt')->status, $row('src/differs.txt')->status])->toBe([Status::SAME, Status::DIFFERENT])
        ->and(($this->names)($view->render()))->toContain('run-0', 'line')->not->toContain('bar', 'stop', 'errors');
});

it('shows in the dialog what is selected, and the filters only when they hide something', function () {
    $counter = new SelectionCounter($this->workspace, $this->tab, $this->loop);
    $dialog = ($this->view)('compare-contents', ['counter' => $counter, 'method' => Method::BINARY]);
    $counter->start();
    expect($dialog->counts(Side::LEFT))->toBe(['0 file(s)', '0 folder(s)', '0.00 KB']);

    ($this->until)(fn () => ! $counter->isCounting());
    expect($dialog->counts(Side::LEFT))->toBe(['2 file(s)', '1 folder(s)', '0.02 KB'])
        ->and($dialog->methods())->toBe(['CRC comparison', 'Binary comparison', 'Rules-based comparison'])
        ->and($dialog->place())->toBe(1)
        ->and(($this->names)($dialog->render()))->toContain('figure', 'method', 'cancel', 'start')->not->toContain('include-hidden');

    $dialog->choose(2);
    expect($dialog->method)->toBe(Method::RULES);

    file_put_contents($this->made->file('left/project/src/.DS_Store'), 'x');
    $this->tab->content->tree->refresh([MemoryFolders::row($this->tab->content->tree, 'src')]);
    $this->workspace->touch($this->tab);
    ($this->until)(fn () => ! $this->tab->content->tree->isReading());
    $counter->includeHidden(true);
    ($this->until)(fn () => ! $counter->isCounting());

    expect(($this->names)($dialog->render()))->toContain('include-hidden')
        ->and($dialog->counts(Side::LEFT)[0])->toBe('3 file(s)');
});
