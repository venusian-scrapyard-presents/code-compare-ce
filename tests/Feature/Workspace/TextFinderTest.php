<?php

use App\Sessions\TextFilter;
use App\Text\Side;
use App\Workspace\TextDialog;
use App\Workspace\TextFinder;
use Tests\Fixtures\AnsweredTextQuestion;
use Tests\Fixtures\HeldClipboard;
use Tests\Fixtures\OpenTexts;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->it = new OpenTexts;
    $this->question = new AnsweredTextQuestion;
    $this->finder = new TextFinder($this->it->workspace, $this->question, $this->it->questions, new HeldClipboard, $this->it->loop, most: 50);
    $this->open = function (string $left, string $right): void {
        $this->tab = $this->it->open($left, $right);
        $this->text = $this->tab->content;
        $this->text->see(5.0, 100.0);
        $this->text->selection->place(Side::LEFT, 0);
    };
    $this->search = function (string $text, bool $replacesAll = false, mixed ...$how): void {
        $this->finder->ask($this->tab, $replacesAll || isset($how['replacement']));
        $this->question->form->query = $this->question->form->query->with(...['text' => $text, ...$how]);
        $this->question->form->replacesAll = $replacesAll;
        $this->question->answer(true);
    };
    $this->at = function (): array {
        $selection = $this->text->selection;

        return [$selection->side->name, $selection->row, ...array_column($selection->ends(), 1)];
    };
    $this->both = fn () => array_map(fn (Side $side) => $this->text->editing->comparison->document($side)->text(), Side::cases());
});

afterEach(function () {
    $this->it->files->remove();
    StoredApp::end($this);
});

it('asks what to search for, selects the next match, and goes on from there', function () {
    ($this->open)("one\ntwo one\n", "one\nthree\n");
    ($this->search)('ONE');
    expect($this->question->asked)->toBe([TextDialog::FIND])->and(($this->at)())->toBe(['LEFT', 0, 0, 3])->and($this->text->notice)->toBeNull();

    $this->finder->find($this->tab, 1);
    expect(($this->at)())->toBe(['LEFT', 1, 4, 7]);

    $this->finder->find($this->tab, 1);
    expect(($this->at)())->toBe(['RIGHT', 0, 0, 3]);

    $this->finder->find($this->tab, 1);
    expect(($this->at)())->toBe(['LEFT', 0, 0, 3])->and($this->text->notice)->toBe('The search reached the end, and went on from the start.');

    $this->finder->find($this->tab, -1);
    expect(($this->at)())->toBe(['RIGHT', 0, 0, 3])->and($this->text->notice)->toBe('The search reached the start, and went on from the end.');
});

it('does nothing when the user cancels, and asks nothing while something else is asked', function () {
    ($this->open)('one', 'one');
    $this->finder->ask($this->tab);
    $this->question->form->query = $this->question->form->query->with(text: 'one');
    $this->finder->ask($this->tab);
    $this->question->answer(false);

    expect($this->question->asked)->toHaveCount(1)
        ->and($this->finder->query->text)->toBe('')
        ->and($this->text->selection->isEmpty())->toBeTrue();
});

it('says what was not found, and stays', function () {
    ($this->open)("one\ntwo", 'one');
    $this->text->selection->place(Side::LEFT, 1, 2);
    ($this->search)('x');

    expect($this->text->notice)->toBe('“x” was not found.')->and(($this->at)())->toBe(['LEFT', 1, 2, 2]);
});

it('begins with what is selected in one line, unless an expression is searched for', function () {
    ($this->open)("one two\nthree", 'one');
    $this->text->selection->select(Side::LEFT, 0, 4, 0, 7);
    $this->finder->ask($this->tab);
    expect($this->question->form->query->text)->toBe('two');
    $this->question->answer(true);
    expect(($this->at)())->toBe(['LEFT', 0, 4, 7]);

    $this->text->selection->select(Side::LEFT, 0, 4, 1, 2);
    expect($this->finder->hasSelection($this->tab))->toBeFalse();

    ($this->search)('t.', isExpression: true);
    $this->text->selection->select(Side::LEFT, 0, 0, 0, 3);
    $this->finder->ask($this->tab);
    expect($this->question->form->query->text)->toBe('t.');
    $this->question->answer(false);

    $this->finder->useSelection($this->tab);
    expect($this->finder->query)->toMatchObject(['text' => 'one', 'isExpression' => false])
        ->and($this->text->notice)->toBe('Find Next goes to “one”.');
});

it('selects whole rows while lines are, and leaves the row it is on', function () {
    ($this->open)("xx\na\nx", 'b');
    $this->text->show($this->text->display->with(fullEdit: false));
    $this->text->selection->selectRows(Side::LEFT, [0]);
    ($this->search)('x');
    expect($this->text->selection->rows($this->text->rows))->toBe([0]);

    $this->finder->find($this->tab, 1);
    expect($this->text->selection->isOfRows())->toBeTrue()->and($this->text->selection->row)->toBe(2);
});

it('scrolls to what it finds', function () {
    ($this->open)(str_repeat("a\n", 100).str_repeat(' ', 300)."x\n", "a\n");
    ($this->search)('x');

    expect($this->text->viewport->top)->toBeGreaterThan(90.0)->and($this->text->across->top)->toBeGreaterThan(100.0);
});

it('replaces what is selected when that is a match, and goes to the next', function () {
    ($this->open)("one one\n", "one\n");
    ($this->search)('one', replacement: 'oneone');
    expect(($this->both)())->toBe(["one one\n", "one\n"]);

    $this->finder->replace($this->tab);
    expect(($this->both)())->toBe(["oneone one\n", "one\n"])->and(($this->at)())->toBe(['LEFT', 0, 7, 10]);

    $this->finder->replace($this->tab);
    $this->finder->replace($this->tab);
    expect(($this->both)())->toBe(["oneone oneone\n", "oneone\n"]);

    $this->text->editing->undo();
    expect(($this->both)())->toBe(["oneone oneone\n", "one\n"]);
});

it('only goes to the next when something else is selected, and leaves the undo before it as it was', function () {
    ($this->open)("ab one\n", "x\n");
    $this->it->type($this->tab, Side::LEFT, 'z');
    $this->text->editing->attach('before', 'after');
    ($this->search)('one', replacement: '1');
    $this->text->selection->select(Side::LEFT, 0, 0, 0, 2);
    $this->finder->replace($this->tab);

    expect(($this->both)()[0])->toBe("zab one\n")
        ->and(($this->at)())->toBe(['LEFT', 0, 4, 7])
        ->and($this->text->editing->undo())->toBe('before')
        ->and($this->text->editing->redo())->toBe('after');
});

it('replaces every match on both sides in one step, and says how many', function () {
    ($this->open)("a b a\nc\n", "a\nb\n");
    $this->text->selection->select(Side::LEFT, 0, 4, 0, 5);
    ($this->search)('a', replacesAll: true, replacement: 'xyz');

    expect(($this->both)())->toBe(["xyz b xyz\nc\n", "xyz\nb\n"])
        ->and($this->text->notice)->toBe('3 matches were replaced.')
        ->and($this->text->selection->isEmpty())->toBeTrue()
        ->and($this->tab->isChanged())->toBeTrue();

    $this->text->editing->undo();
    expect(($this->both)())->toBe(["a b a\nc\n", "a\nb\n"]);
});

it('leaves hidden lines and the other side as they are, and says so', function () {
    ($this->open)("a\nax\n", "a\nay\n");
    $session = $this->text->session;
    $this->it->workspace->changeSession($this->tab, $session->with($session->settings->with(filter: TextFilter::DIFFERENCES)));
    ($this->search)('a', replacesAll: true, replacement: 'b', sides: App\Text\Searching\SearchedSides::LEFT);

    expect(($this->both)())->toBe(["a\nbx\n", "a\nay\n"])
        ->and($this->text->notice)->toBe('One match was replaced. Hidden lines were left as they are.');
});

it('leaves out a side that can only be read, and says why when there is no other', function () {
    ($this->open)("a\n", "a\n");
    $this->text->editing->allowEditing(Side::RIGHT, false);
    ($this->search)('a', replacesAll: true, replacement: 'b');
    expect(($this->both)())->toBe(["b\n", "a\n"])
        ->and($this->text->notice)->toBe('One match was replaced. The right side can only be read.');

    ($this->search)('a', replacesAll: true, replacement: 'b', sides: App\Text\Searching\SearchedSides::RIGHT);
    expect($this->text->notice)->toBe($this->text->editing->whyReadOnly(Side::RIGHT));

    $this->text->selection->place(Side::RIGHT, 0);
    ($this->search)('a', replacement: 'b');
    $this->finder->replace($this->tab);
    expect(($this->both)()[1])->toBe("a\n")->and($this->text->notice)->toBe($this->text->editing->whyReadOnly(Side::RIGHT));
});

it('asks before it changes a file that looks binary, for each side', function () {
    ($this->open)("a\x01\x02\n", "a\x01\x02b\n");
    ($this->search)('a', replacesAll: true, replacement: 'c');
    expect($this->it->questions->asked)->toHaveCount(1)->and(($this->both)())->toBe(["a\x01\x02\n", "a\x01\x02b\n"]);

    $this->it->questions->answer('Edit');
    expect($this->it->questions->asked)->toHaveCount(2);

    $this->it->questions->answer('Edit');
    expect(($this->both)())->toBe(["c\x01\x02\n", "c\x01\x02b\n"])->and($this->text->notice)->toBe('2 matches were replaced.');
});

it('refuses to change more lines at once than it can hold', function () {
    ($this->open)(str_repeat("a\n", 51), "b\n");
    ($this->search)('a', replacesAll: true, replacement: 'c');

    expect($this->text->notice)->toStartWith('There are matches in 51 lines, and no more than 50 can be changed at once.')
        ->and($this->text->editing->canUndo())->toBeFalse();
});

describe('a long text', function () {
    beforeEach(function () {
        ($this->open)(str_repeat(str_repeat('a', 2_000)."\n", 2_000).'x', str_repeat(str_repeat('a', 2_000)."\n", 2_000));
    });

    it('is searched a part at a time, and says so meanwhile', function () {
        ($this->search)('x');
        expect($this->text->notice)->toBe('Searching for “x”…')->and($this->text->selection->isEmpty())->toBeTrue();

        $this->it->loop->turns(20);
        expect(($this->at)())->toBe(['LEFT', 2_000, 0, 1])->and($this->text->notice)->toBeNull();
    });

    it('is searched no further once the user goes elsewhere or types', function (Closure $act) {
        ($this->search)('x');
        $act->call($this);
        $at = ($this->at)();
        $this->it->loop->turns(20);

        expect(($this->at)())->toBe($at)->and($this->text->notice)->toBeNull();
    })->with([
        'goes elsewhere' => [fn () => $this->text->selection->place(Side::LEFT, 3)],
        'types' => [fn () => $this->it->type($this->tab, Side::RIGHT, 'z')],
    ]);

    it('is searched for what was asked last', function () {
        ($this->search)('x');
        ($this->search)('a', replacement: '');
        $this->it->loop->turns(20);

        expect(($this->at)())->toBe(['LEFT', 0, 0, 1]);
    });

    it('lets go when the tab is closed', function () {
        ($this->search)('x');
        $this->it->workspace->close($this->tab);
        $this->it->loop->turns(20);

        expect($this->text->selection->isEmpty())->toBeTrue();
    });
});

it('waits until the texts are free', function () {
    ($this->open)("a\nx", 'a');
    $this->text->ask(App\Workspace\TextWork::RECOMPARE);
    ($this->search)('x');
    expect($this->text->selection->isEmpty())->toBeTrue();

    $this->it->workspace->touch($this->tab);
    $this->it->loop->turns(6);
    expect(($this->at)())->toBe(['LEFT', 1, 0, 1]);
});

it('puts the caret at the start of its line when that was made shorter, and leaves it where the line stayed', function (int $row, int $offset, array $at) {
    ($this->open)("aaaa\nbcd\n", "x\n");
    $this->text->selection->place(Side::LEFT, $row, $offset);
    ($this->search)('a', replacesAll: true, replacement: '');
    expect(($this->at)())->toBe($at);

    $this->it->workspace->touch($this->tab);
    new App\Workspace\TextEditor($this->it->workspace, $this->tab, new HeldClipboard, $this->it->questions)->type('!');
    expect($this->text->text(Side::LEFT, $row))->toBe($row === 0 ? '!' : 'bc!d');
})->with([[0, 4, ['LEFT', 0, 0, 0]], [1, 2, ['LEFT', 1, 2, 2]]]);
