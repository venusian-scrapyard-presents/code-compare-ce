<?php

use App\Commands\Registry;
use App\Sessions\Session;
use App\Sessions\TextFilter;
use App\Text\Alignment\AlignmentMode;
use App\Text\Searching\Query;
use App\Text\Searching\SearchedSides;
use App\Text\Settings;
use App\Text\Side;
use App\Workspace\Forms\FindForm;
use App\Workspace\Forms\Form;
use App\Workspace\Forms\GoToForm;
use App\Workspace\Forms\RulesForm;
use App\Workspace\TextDialog;
use App\Workspace\TextFinder;
use App\Workspace\TextQuestion;
use App\Workspace\TextWork;
use App\Workspace\Workspace;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Views\Elements\Element;
use Surface\Toolkits\Views\Sharp;
use Tests\Fixtures\AnsweredTextQuestion;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\StandInWindow;
use Tests\Fixtures\StoredApp;

/*
 * The dialogs of the text comparison and the commands that open them: what is done in a dialog reaches its form,
 * and what the form says is done.
 */

beforeEach(function () {
    $this->question = new AnsweredTextQuestion;
    $this->app = StoredApp::boot(fn ($app) => $app->registerInstance(TextQuestion::class, $this->question));
    $this->workspace = $this->app->make(Workspace::class);
    $this->commands = $this->app->make(Registry::class);
    $this->window = new StandInWindow;
    $this->show = function (TextDialog $dialog, Form $form): object {
        $view = new ($this->app->make(Sharp::class)->view("components.{$dialog->value}"))()->assign(['form' => $form]);
        $this->answers = $this->window->holdInDialog($view, $this->app);

        return $view;
    };
    $this->part = function (object $view, string $name): ?Element {
        $find = function (Element $in) use (&$find, $name): ?Element {
            foreach (array_filter($in->children()) as $child) {
                if (! is_null($found = $child->named() === $name ? $child : $find($child))) {
                    return $found;
                }
            }

            return null;
        };

        return $find($view->render());
    };
    $this->do = fn (object $view, string $name, mixed ...$given) => ($this->part)($view, $name)->handlers()[$given === [] ? 'click' : 'change'](...$given);
    $this->of = fn (object $view, string $name, string $what): mixed => (fn () => $this->{$what})->call(($this->part)($view, $name));
    $this->open = function (array $rows): void {
        $this->tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
        $this->text = $this->tab->content;
        $this->text->load(EditedPairs::aligned($rows));
        $this->text->begin();
        $this->text->finish();
        $this->text->see(5.0, 200.0);
    };
});

afterEach(function () {
    $this->app->get('thread-workers')->shutDown();
    StoredApp::end($this);
});

it('opens, and answers that it is agreed to once it can be, or that it is cancelled', function (TextDialog $dialog, Form $form, string $agree) {
    $view = ($this->show)($dialog, $form);
    expect(($this->part)($view, 'title'))->not->toBeNull();
    ($this->do)($view, $agree);
    expect($this->answers[0]->answer)->toBeTrue();

    $view = ($this->show)($dialog, $form);
    ($this->do)($view, 'cancel');
    expect($this->answers[0]->cancelled)->toBeTrue();
})->with([
    'find' => [TextDialog::FIND, new FindForm(new Query('a')), 'start'],
    'replace' => [TextDialog::FIND, new FindForm(new Query('a'), true), 'start'],
    'replace all' => [TextDialog::FIND, new FindForm(new Query('a'), true), 'all'],
    'go to' => [TextDialog::GO_TO, new GoToForm(['LEFT' => 1, 'RIGHT' => 1], Side::LEFT, '1'), 'start'],
    'rules' => [TextDialog::RULES, new RulesForm(new Settings), 'start'],
]);

it('does not answer before it can', function (TextDialog $dialog, Form $form) {
    $view = ($this->show)($dialog, $form);
    $view->start();

    expect($this->answers)->toHaveCount(0)->and(($this->of)($view, 'start', 'enabled'))->toBeFalse();
})->with([
    [TextDialog::FIND, new FindForm(new Query)],
    [TextDialog::GO_TO, new GoToForm(['LEFT' => 1, 'RIGHT' => 1], Side::LEFT, '2')],
    [TextDialog::RULES, (function () {
        $form = new RulesForm(new Settings);
        $form->skew = '';

        return $form;
    })()],
]);

it('takes what to search for and how', function () {
    $form = new FindForm(new Query, isReplacing: true);
    $view = ($this->show)(TextDialog::FIND, $form);

    foreach (['text' => 'a', 'replacement' => 'b', 'case' => true, 'words' => true, 'expression' => true, 'wrap' => false, 'sides' => 2] as $part => $given) {
        ($this->do)($view, $part, $given);
    }

    expect($form->query)->toEqual(new Query('a', 'b', true, true, true, false, SearchedSides::RIGHT));
    ($this->do)($view, 'all');
    expect($form->replacesAll)->toBeTrue()
        ->and(($this->part)(($this->show)(TextDialog::FIND, new FindForm(new Query)), 'replacement'))->toBeNull();
});

it('takes a line and a side', function () {
    $form = new GoToForm(['LEFT' => 9, 'RIGHT' => 9], Side::LEFT);
    $view = ($this->show)(TextDialog::GO_TO, $form);
    ($this->do)($view, 'line', '7:2');
    ($this->do)($view, 'sides', 1);

    expect($form->place())->toBe([7, 2])->and($form->side)->toBe(Side::RIGHT);
});

it('takes each rule', function () {
    $form = new RulesForm(new Settings, losesHistory: true);
    $view = ($this->show)(TextDialog::RULES, $form);
    expect(($this->part)($view, 'history'))->not->toBeNull();

    foreach (['leading' => true, 'embedded' => true, 'trailing' => true, 'case' => false, 'endings' => true, 'orphans' => true, 'closeness' => false, 'apart' => true, 'for-new' => true, 'ways' => 1, 'skew-lines' => '5'] as $part => $given) {
        ($this->do)($view, $part, $given);
    }

    expect($form->rules())->toEqual(new Settings(
        new App\Text\Importance(true, true, true, true, false), true, true, false, AlignmentMode::PATIENCE, 5, false, true,
    ))->and($form->isForNew)->toBeTrue()
        ->and(($this->of)($view, 'closeness', 'enabled'))->toBeFalse();

    ($this->do)($view, 'defaults');
    expect($form->rules())->toEqual(new Settings);
});

it('has a Search menu on a text comparison only', function () {
    $titles = fn () => array_map(fn (Menu $menu) => $menu->title, $this->app['config']->get('ui-toolkits.menus.default')->menus());
    $this->app->make(App\Window\CommandMenus::class)->connect();
    expect($titles())->not->toContain('Search');

    ($this->open)(['a|a']);
    expect($titles())->toBe(['', 'File', 'Edit', 'Search', 'View', 'Actions', 'Window']);
});

it('can find the next only once something was searched for', function () {
    $can = fn () => array_values(array_filter(
        ['find', 'find-next', 'find-previous', 'find-selection', 'replace', 'replace-next', 'go-to-line', 'rules'],
        fn (string $id) => $this->commands->isEnabled("text.{$id}"),
    ));
    $this->workspace->start(Session::text('/left.txt', '/right.txt'));
    expect($can())->toBe([]);

    ($this->open)(['ab|a', 'a|a']);
    expect($can())->toBe(['find', 'replace', 'go-to-line', 'rules']);

    $this->text->selection->select(Side::LEFT, 0, 0, 0, 1);
    $this->commands->run('text.find-selection');
    expect($can())->toBe(['find', 'find-next', 'find-previous', 'find-selection', 'replace', 'replace-next', 'go-to-line', 'rules']);

    $this->commands->run('text.find-next');
    expect([$this->text->selection->side, $this->text->selection->row])->toBe([Side::LEFT, 1]);
    $this->commands->run('text.find-previous');
    expect([$this->text->selection->side, $this->text->selection->row])->toBe([Side::LEFT, 0]);

    $this->commands->run('text.replace-next');
    expect(EditedPairs::rows($this->text->editing)[0])->toBe('b|a');

    $this->text->show($this->text->display->with(fullEdit: false));
    expect($can())->not->toContain('replace-next');
});

it('opens the dialogs by their commands', function () {
    ($this->open)(['a|a']);

    foreach (['find' => TextDialog::FIND, 'replace' => TextDialog::FIND, 'go-to-line' => TextDialog::GO_TO, 'rules' => TextDialog::RULES] as $id => $dialog) {
        $this->commands->run("text.{$id}");
        expect(array_last($this->question->asked))->toBe($dialog);
        $id === 'replace' && expect($this->question->form->isReplacing)->toBeTrue();
        $this->question->answer(false);
    }

    expect($this->question->asked)->toHaveCount(4);
});

it('goes to a line of a side, beginning with the one the caret is on', function () {
    ($this->open)(['a|a', "\tbcd|~", 'c|x', 'd|dd']);
    $this->text->selection->place(Side::LEFT, 1, 2);
    $this->commands->run('text.go-to-line');
    expect($this->question->form->typed)->toBe('2:10');

    $this->question->form->typed = '3:2';
    $this->question->form->side = Side::RIGHT;
    $this->question->answer(true);
    expect([$this->text->selection->side, $this->text->selection->row, $this->text->selection->offset])->toBe([Side::RIGHT, 3, 1]);

    $this->commands->run('text.go-to-line');
    $this->question->form->side = Side::LEFT;
    $this->question->form->typed = '2:9';
    $this->question->answer(true);
    expect([$this->text->selection->row, $this->text->selection->offset])->toBe([1, 1]);
});

it('selects the line it goes to while lines are selected whole', function () {
    ($this->open)(['a|a', 'b|b']);
    $this->text->show($this->text->display->with(fullEdit: false));
    $this->commands->run('text.go-to-line');
    $this->question->form->typed = '2';
    $this->question->answer(true);

    expect($this->text->selection->rows($this->text->rows))->toBe([1]);
});

it('stays where it is when a filter hides the line, and says so', function () {
    ($this->open)(['a|b', 'same|same', 'c|d']);
    $session = $this->text->session;
    $this->workspace->changeSession($this->tab, $session->with($session->settings->with(filter: TextFilter::DIFFERENCES)));
    $this->commands->run('text.go-to-line');
    $this->question->form->typed = '2';
    $this->question->answer(true);

    expect($this->text->notice)->toBe('Line 2 is hidden. Show all lines to go to it.')->and($this->text->selection->row)->toBe(0);
});

it('has the texts compared again from the Rules button', function () {
    ($this->open)(['a|b']);
    $this->commands->run('text.rules');
    $this->question->form->weigh(caseSensitive: false);
    $this->question->answer(true);

    expect($this->text->wanted)->toBe(TextWork::RECOMPARE)->and($this->commands->isEnabled('text.rules'))->toBeFalse();
});

it('does nothing from the menu while a dialog is open', function () {
    ($this->open)(['a|a']);
    $this->commands->run('text.rules');
    $this->app->make(App\Window\CommandMenus::class)->run('text.select-all');

    expect($this->text->selection->isOfRows())->toBeFalse();
});

it('keeps what was searched for from one tab to the next', function () {
    ($this->open)(['a|a']);
    $this->commands->run('text.find');
    $this->question->form->query = new Query('zz');
    $this->question->answer(true);
    ($this->open)(['b|zz']);
    $this->commands->run('text.find-next');

    expect($this->text->selection->side)->toBe(Side::RIGHT)
        ->and($this->app->make(TextFinder::class)->query->text)->toBe('zz');
});
