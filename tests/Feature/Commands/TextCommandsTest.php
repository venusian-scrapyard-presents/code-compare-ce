<?php

use App\Commands\Command;
use App\Commands\Registry;
use App\Commands\TextCommands;
use App\Commands\TextEditCommands;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\Sessions;
use App\Sessions\TextFilter;
use App\Text\Side;
use App\Workspace\TabKind;
use App\Workspace\Workspace;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\HeldClipboard;
use Tests\Fixtures\StoredApp;

// Rows 2 and 3 are a section, row 9 differs by whitespace only, and row 14 is on the right only.
beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->sessions = new Sessions;
    $this->workspace = new Workspace($this->sessions, new AppSettings);
    $this->commands = new Registry($this->workspace)->add(...TextCommands::all());
    $this->tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
    $this->text = $this->tab->content;
    $this->text->load(EditedPairs::aligned([
        'a|a', 'b|b', 'c1|c2', 'd1|d2', 'e|e', 'f|f', 'g|g', 'h|h', 'i|i', 'j  j|j j', 'k|k', 'l|l', 'm|m', 'n|n', '~|new', 'o|o',
    ]));
    $this->text->see(8.0, 200.0);
    $this->run = fn (string $command) => $this->commands->run("text.{$command}");
    $this->can = fn (string $command) => $this->commands->isEnabled("text.{$command}");
    $this->is = fn (string $command) => $this->commands->isChecked("text.{$command}");
    $this->selected = fn () => $this->text->selection->rows($this->text->rows);
});

afterEach(fn () => StoredApp::end($this));

it('belongs to text comparisons, and mostly needs one that was read', function () {
    foreach (TextCommands::all() as $command) {
        expect($command->tab)->toBe(TabKind::TEXT)
            ->and($command->id)->toStartWith('text.');
    }

    $this->workspace->changeSession($this->tab, Session::text('/left.txt', '/other.txt'));
    $needsText = array_filter(TextCommands::all(), fn (Command $command) => ! $this->commands->isEnabled($command->id));

    expect(array_column($needsText, 'id'))->toEqualCanonicalizing([
        'text.select-all', 'text.select-section', 'text.next-section', 'text.previous-section', 'text.next-difference',
        'text.previous-difference', 'text.go-left', 'text.go-right', 'text.go-next', 'text.go-previous',
        'text.expand-gap', 'text.collapse-gap',
    ]);
});

it('has menus made of commands on texts', function () {
    $this->commands->add(...new TextEditCommands(new HeldClipboard, new AnsweredQuestions)->all());
    $ids = array_merge(...TextCommands::contextMenu(), ...TextCommands::thumbnailMenu(), ...TextCommands::barMenu(true), ...TextCommands::barMenu(false));

    expect(array_filter($ids, $this->commands->has(...)))->toBe($ids);
});

it('has its keys', function () {
    $keys = array_filter(array_column(TextCommands::all(), 'shortcut', 'id'));

    expect($keys)->toBe([
        'text.select-all' => 'Primary+A',
        'text.select-section' => 'Primary+D',
        'text.full-edit' => 'Alt+Enter',
        'text.show-all' => 'Primary+1',
        'text.show-differences' => 'Primary+2',
        'text.show-same' => 'Primary+3',
        'text.next-section' => 'Alt+Down',
        'text.previous-section' => 'Alt+Up',
        'text.next-difference' => 'Ctrl+Alt+Down',
        'text.previous-difference' => 'Ctrl+Alt+Up',
        'text.go-left' => 'Ctrl+Shift+Left',
        'text.go-right' => 'Ctrl+Shift+Right',
        'text.go-next' => 'F6',
        'text.go-previous' => 'Shift+F6',
    ]);
});

it('shows the differences, what is the same, or everything, and the session remembers it', function () {
    ($this->run)('show-differences');
    expect($this->text->rows->rows())->toBe([2, 3, 9, 14])
        ->and(($this->is)('show-differences'))->toBeTrue()
        ->and(($this->is)('show-all'))->toBeFalse()
        ->and($this->sessions->recent(SessionKind::TEXT)[0]->settings->filter)->toBe(TextFilter::DIFFERENCES);

    ($this->run)('show-same');
    expect($this->text->rows->has(2))->toBeFalse()->and($this->text->rows->has(4))->toBeTrue();

    ($this->run)('show-all');
    expect($this->text->rows->count())->toBe(16);
});

it('shows rows around the differences while only those are shown', function () {
    ($this->run)('show-context');
    expect($this->text->rows->count())->toBe(16);

    ($this->run)('show-differences');
    expect($this->text->rows->rows())->toBe([0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15]);

    ($this->run)('ignore-unimportant');
    expect($this->text->rows->rows())->toBe([0, 1, 2, 3, 4, 5, 6, 11, 12, 13, 14, 15]);
});

it('takes unimportant differences for none, which the session remembers too', function () {
    expect($this->text->sections)->toBe([2, 1]);

    ($this->run)('ignore-unimportant');
    expect($this->text->sections)->toBe([2, 0])
        ->and(($this->is)('ignore-unimportant'))->toBeTrue()
        ->and($this->sessions->recent(SessionKind::TEXT)[0]->settings->comparison->ignoreUnimportant)->toBeTrue();

    ($this->run)('next-section');
    ($this->run)('next-section');
    expect(($this->selected)())->toBe([14]);
});

it('keeps the caret on a row that is shown, at its height on screen', function () {
    $this->text->selection->place(Side::RIGHT, 11, 1);
    $this->text->viewport->scrollTo(6.0);
    ($this->run)('show-differences');
    expect($this->text->selection->row)->toBe(9);

    // Two rows and two bars were above it, each bar 8 points high and a row 15.
    ($this->run)('show-all');
    expect($this->text->selection->row)->toBe(9)
        ->and($this->text->viewport->top)->toEqualWithDelta(9 - 2 - 16 / 15, 1e-6);
});

it('goes through the sections and the differences', function () {
    ($this->run)('next-section');
    expect(($this->selected)())->toBe([2, 3]);

    ($this->run)('next-difference');
    expect([$this->text->selection->row, $this->text->selection->offset])->toBe([9, 2]);

    ($this->run)('previous-section');
    expect(($this->selected)())->toBe([2, 3]);

    ($this->run)('previous-section');
    expect($this->text->notice)->toBe('There are no more differences above.');
});

it('selects all lines, or the section the caret is in', function () {
    expect(($this->can)('select-section'))->toBeFalse();
    ($this->run)('select-all');
    expect(($this->selected)())->toBe(range(0, 15));

    $this->text->selection->place(Side::LEFT, 3, 1);
    ($this->run)('select-section');
    expect(($this->selected)())->toBe([2, 3]);
});

it('goes over to the other side', function () {
    expect(($this->can)('go-left'))->toBeFalse();
    ($this->run)('go-right');
    expect($this->text->selection->side)->toBe(Side::RIGHT)->and(($this->can)('go-right'))->toBeFalse();

    ($this->run)('go-next');
    expect($this->text->selection->side)->toBe(Side::LEFT);

    ($this->run)('go-previous');
    expect($this->text->selection->side)->toBe(Side::RIGHT);
});

it('turns the parts of the view on and off', function (string $command, string $part) {
    $before = $this->text->display->{$part};
    ($this->run)($command);

    expect($this->text->display->{$part})->toBe(! $before)
        ->and(($this->is)($command))->toBe(! $before);
})->with([
    ['full-edit', 'fullEdit'], ['show-context', 'context'], ['whitespace', 'whitespace'], ['line-numbers', 'lineNumbers'],
    ['thumbnail', 'thumbnail'], ['thumbnail-scrolling', 'thumbnailScrolls'], ['hidden-counts', 'hiddenCounts'],
    ['details', 'details'],
]);

it('shows no line numbers to begin with, and the details of the current line', function () {
    expect(($this->is)('line-numbers'))->toBeFalse()->and(($this->is)('details'))->toBeTrue();
});

it('hides the thumbnail from its own menu', function () {
    ($this->run)('hide-thumbnail');

    expect($this->text->display->thumbnail)->toBeFalse()
        ->and(($this->can)('hide-thumbnail'))->toBeFalse();
});

it('expands and collapses the gap whose menu was opened', function () {
    ($this->run)('show-differences');
    expect(($this->can)('expand-gap'))->toBeFalse();

    $this->text->bar = 4;
    ($this->run)('expand-gap');
    expect($this->text->rows->rows())->toBe([2, 3, 4, 5, 6, 7, 8, 9, 14])
        ->and(($this->can)('expand-gap'))->toBeFalse();

    ($this->run)('collapse-gap');
    expect($this->text->rows->rows())->toBe([2, 3, 9, 14]);
});

it('goes back to the difference before, and to the other side', function () {
    $this->text->selection->place(Side::RIGHT, 14);
    ($this->run)('previous-difference');
    expect($this->text->selection->row)->toBeLessThan(14);

    $this->text->selection->place(Side::RIGHT, 2);
    expect(($this->can)('go-right'))->toBeFalse();

    ($this->run)('go-left');
    expect([$this->text->selection->side, $this->text->selection->row])->toBe([Side::LEFT, 2])
        ->and(($this->can)('go-left'))->toBeFalse();
});
