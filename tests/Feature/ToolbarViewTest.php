<?php

use App\Folders\DisplayFilter;
use App\Sessions\Session;
use App\Workspace\Questions;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Surface\Toolkits\Views\Component;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\StandInWindow;
use Tests\Fixtures\StoredApp;

/*
 * The toolbars as they describe themselves, with no window and no toolkit, and what their buttons do.
 */

beforeEach(function () {
    $this->questions = new AnsweredQuestions;
    $this->app = StoredApp::boot(fn (object $app) => $app->registerSingleton(Questions::class, fn () => $this->questions));
    $this->workspace = $this->app->make(Workspace::class);
    $this->view = fn (string $name): Component => new ($this->app->make(Sharp::class)->view("components.{$name}"))()
        ->assign(['tab' => $this->workspace->active]);
    $this->find = function (Element $in, string ...$path) use (&$find): Element {
        foreach ($path as $name) {
            $in = array_find(array_filter($in->children()), fn (Element $child) => in_array($name, [$child->named(), $child->keyed()], true))
                ?? throw new RuntimeException("There is no [{$name}].");
        }

        return $in;
    };
    $this->click = function (string $button, string ...$part): void {
        ($this->find)(($this->view)('command-bar')->render(), 'buttons', $button, ...($part ?: ['ground', 'button']))->handlers()['click']();
    };
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    StoredApp::end($this);
});

it('has a place for each button, with an arrow beside those that have a menu', function () {
    $this->workspace->start(Session::folders('/left', '/right'));
    $bar = ($this->view)('command-bar')->render();
    $buttons = array_filter(($this->find)($bar, 'buttons')->children());
    $with = fn (string $part) => array_values(array_map(
        fn (Element $button) => $button->named(),
        array_filter($buttons, fn (Element $button) => array_any(array_filter($button->children()), fn (Element $child) => $child->named() === $part)),
    ));

    expect($buttons)->toHaveCount(16)
        ->and($with('arrow'))->toBe(['sessions', 'show-differences', 'structure'])
        ->and($with('line'))->toBe(['show-all', 'structure', 'ignore-unimportant'])
        ->and(($this->find)($bar, 'filters', 'button')->handlers())->toHaveKey('click')
        ->and(($this->find)($bar, 'peek', 'button')->handlers())->toHaveKey('click');
});

it('filters, says what is not there yet, and goes home, by its buttons', function () {
    $tab = $this->workspace->start(Session::folders('/left', '/right'));
    $tab->content->load(new MemoryFolders(['a' => '1', 'b' => '1'], ['a' => '1', 'b' => '2'])->readTree());

    ($this->click)('show-differences');
    expect($tab->content->tree->filters->display)->toBe(DisplayFilter::DIFFERENCES);

    ($this->click)('rules');
    ($this->click)('show-same');
    expect($this->questions->asked)->toBe(['Rules is not available yet.'])
        ->and($tab->content->tree->filters->display)->toBe(DisplayFilter::DIFFERENCES);

    $this->questions->answer('OK');
    ($this->click)('sessions', 'arrow');
    expect($this->questions->asked)->toBe(['Rules is not available yet.', 'Sessions is not available yet.']);

    $this->questions->answer('OK');
    ($this->click)('home');
    expect($this->workspace->active->kind())->toBe(TabKind::HOME);
});

it('has a bar for the text view, with its own commands', function () {
    $tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
    $tab->content->load(EditedPairs::aligned(['a|a', 'b|c']));
    $was = $tab->content->display->context;

    ($this->click)('show-context');
    expect($tab->content->display->context)->toBe(! $was);
});

it('compares what the filter field lets in, and shows the filter as it was understood', function () {
    $tab = $this->workspace->start(Session::folders('/left', '/right'));
    $tab->content->load(new MemoryFolders(['a.php' => '1', 'b.txt' => '1'], ['a.php' => '1', 'b.txt' => '2'])->readTree());
    $view = ($this->view)('folder-view');
    expect($view->filterText())->toBe('*.*')
        ->and($view->filterChoices())->toBe(['*.*']);

    $view->typeFilter('*.p');
    expect($view->filterText())->toBe('*.p')
        ->and($tab->content->tree->visibleCount())->toBe(2);

    $view->restoreFilter();
    expect($view->filterText())->toBe('*.*');

    $view->typeFilter(' *.php ;');
    $view->acceptFilter(' *.php ;');
    expect(MemoryFolders::shown($tab->content->tree))->toBe(['a.php'])
        ->and($view->filterText())->toBe('*.php')
        ->and($view->filterChoices())->toBe(['*.*', '*.php']);
});

it('opens the menu of a button under it', function (string $button, array $part, array $some) {
    $tab = $this->workspace->start(Session::folders('/left', '/right'));
    $tab->content->load(new MemoryFolders(['a' => '1'], ['a' => '2'])->readTree());
    $tab->content->selection->selectAll();
    $window = new StandInWindow;
    $bar = ($this->view)('command-bar');
    $window->hold($bar);
    ($this->find)($bar->render(), 'buttons', $button, ...$part)->handlers()['click']();

    expect($window->menuIds())->toContain(...$some)
        ->and($window->menuOn)->toEndWith("bar-{$tab->id}.buttons.{$button}.ground");
})->with([
    'the differences, by the arrow' => ['show-differences', ['arrow'], ['folders.show-differences', 'folders.show-orphans']],
    'the structure, by the button' => ['structure', ['ground', 'button'], ['folders.ignore-structure']],
    'the structure, by the arrow' => ['structure', ['arrow'], ['folders.ignore-structure']],
]);
