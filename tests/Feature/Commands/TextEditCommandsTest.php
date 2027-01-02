<?php

use App\Commands\Command;
use App\Commands\Registry;
use App\Commands\TextEditCommands;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Text\Side;
use App\Workspace\TabKind;
use App\Workspace\TextBrowser;
use App\Workspace\Workspace;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\HeldClipboard;
use Tests\Fixtures\StoredApp;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->clipboard = new HeldClipboard;
    $this->commands = new Registry($this->workspace)->add(...new TextEditCommands($this->clipboard, new AnsweredQuestions)->all());
    $this->tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
    $this->text = $this->tab->content;
    $this->text->load(EditedPairs::aligned(['one two|one two', 'b1|b2', 'c|c', 'only|~']));
    $this->text->begin();
    $this->text->finish();
    $this->text->see(8.0, 200.0);
    $this->run = fn (string $command) => $this->commands->run("text.{$command}");
    $this->can = fn (string $command) => $this->commands->isEnabled("text.{$command}");
    $this->rows = fn () => EditedPairs::rows($this->text->editing);
});

afterEach(fn () => StoredApp::end($this));

it('has its keys', function () {
    expect(array_filter(array_column($this->commands->all(), 'shortcut', 'id')))->toBe([
        'text.undo' => 'Primary+Z',
        'text.redo' => 'Primary+Shift+Z',
        'text.cut' => 'Primary+X',
        'text.copy' => 'Primary+C',
        'text.paste' => 'Primary+V',
        'text.delete-to-line-start' => 'Primary+Backspace',
        'text.delete-to-line-end' => 'Ctrl+K',
        'text.delete-to-word-start' => 'Alt+Backspace',
        'text.delete-to-word-end' => 'Alt+Delete',
        'text.insert-line-before' => 'Ctrl+Shift+Enter',
        'text.insert-line-after' => 'Ctrl+Enter',
        'text.indent' => 'Primary+]',
        'text.unindent' => 'Primary+[',
        'text.copy-to-right' => 'Primary+Alt+Right',
        'text.copy-to-left' => 'Primary+Alt+Left',
        'text.copy-line-to-right' => 'Primary+Ctrl+Right',
        'text.copy-line-to-left' => 'Primary+Ctrl+Left',
    ]);
});

it('belongs to text comparisons that have been read', function () {
    $this->workspace->changeSession($this->tab, Session::text('/left.txt', '/other.txt'));

    foreach ($this->commands->all() as $command) {
        expect($command->tab)->toBe(TabKind::TEXT)->and($this->commands->isEnabled($command->id))->toBeFalse();
    }
});

it('does what each says, to the text at the caret', function (string $command, array $rows) {
    $this->text->selection->place(Side::LEFT, 0, 4);
    expect(($this->run)($command))->toBeTrue()->and(($this->rows)())->toBe($rows);
})->with([
    'delete-line' => ['delete-line', ['~|one two', 'b1|b2', 'c|c', 'only|~']],
    'delete-to-line-start' => ['delete-to-line-start', ['two|one two', 'b1|b2', 'c|c', 'only|~']],
    'delete-to-line-end' => ['delete-to-line-end', ['one |one two', 'b1|b2', 'c|c', 'only|~']],
    'delete-word' => ['delete-word', ['one |one two', 'b1|b2', 'c|c', 'only|~']],
    'delete-to-word-start' => ['delete-to-word-start', ['two|one two', 'b1|b2', 'c|c', 'only|~']],
    'delete-to-word-end' => ['delete-to-word-end', ['one |one two', 'b1|b2', 'c|c', 'only|~']],
    'insert-line-before' => ['insert-line-before', ['|~', 'one two|one two', 'b1|b2', 'c|c', 'only|~']],
    'insert-line-after' => ['insert-line-after', ['one two|one two', '|~', 'b1|b2', 'c|c', 'only|~']],
    'indent' => ['indent', ["\tone two|one two", 'b1|b2', 'c|c', 'only|~']],
]);

it('copies across in the direction it names', function () {
    $this->text->selection->place(Side::RIGHT, 1);
    expect($this->commands->title('text.copy-to-other'))->toBe('Copy to Other Side (Left)')
        ->and($this->commands->title('text.copy-line-to-other'))->toBe('Copy Line to Other Side (Left)');

    ($this->run)('copy-to-other');
    expect(($this->rows)()[1])->toBe('b2|b2');

    ($this->run)('undo');
    ($this->run)('copy-to-right');
    expect(($this->rows)()[1])->toBe('b1|b1');

    $this->text->selection->place(Side::LEFT, 3);
    ($this->run)('copy-line-to-left');
    expect(($this->rows)())->toBe(['one two|one two', 'b1|b1', 'c|c']);
});

it('copies only towards a side that can be edited, and only what there is to copy', function () {
    $this->text->selection->place(Side::LEFT, 2);
    expect(($this->can)('copy-to-right'))->toBeFalse()->and(($this->can)('copy-line-to-right'))->toBeFalse();

    $this->text->selection->place(Side::LEFT, 1);
    $this->text->editing->allowEditing(Side::RIGHT, false);
    expect(($this->can)('copy-to-right'))->toBeFalse()
        ->and(($this->can)('copy-to-other'))->toBeFalse()
        ->and(($this->can)('copy-line-to-right'))->toBeFalse()
        ->and(($this->can)('copy-to-left'))->toBeTrue();
});

it('names the step that would be undone or redone', function () {
    expect($this->commands->title('text.undo'))->toBe('Undo')->and(($this->can)('undo'))->toBeFalse();
    $this->text->selection->place(Side::LEFT, 1);
    ($this->run)('copy-to-right');
    expect($this->commands->title('text.undo'))->toBe('Undo Copy to Side')->and(($this->can)('redo'))->toBeFalse();

    ($this->run)('undo');
    expect($this->commands->title('text.undo'))->toBe('Undo')
        ->and($this->commands->title('text.redo'))->toBe('Redo Copy to Side')
        ->and(($this->rows)()[1])->toBe('b1|b2');

    ($this->run)('redo');
    expect(($this->rows)()[1])->toBe('b1|b1');
});

it('cuts, copies and pastes, and reads the clipboard only to paste', function () {
    expect(($this->can)('cut'))->toBeFalse()->and(($this->can)('copy'))->toBeFalse()->and(($this->can)('delete'))->toBeFalse()
        ->and(($this->can)('paste'))->toBeTrue()
        ->and($this->clipboard->reads)->toBe(0);

    $this->text->selection->select(Side::LEFT, 0, 0, 0, 4);
    ($this->run)('copy');
    $this->text->selection->place(Side::RIGHT, 1, 2);
    ($this->run)('paste');
    expect(($this->rows)()[1])->toBe('b1|b2one ')->and($this->clipboard->reads)->toBe(1);

    $this->text->selection->select(Side::LEFT, 0, 3, 0, 7);
    ($this->run)('cut');
    expect(($this->rows)()[0])->toBe('one|one two')->and($this->clipboard->text)->toBe(' two');
});

it('leaves the keys of a text field to it while a path is being typed', function () {
    $this->text->selection->place(Side::LEFT, 1);
    ($this->run)('copy-to-right');
    $this->text->selection->selectRows(Side::LEFT, [0]);
    $this->text->hasKeyboard = false;

    foreach (['undo', 'cut', 'copy', 'paste', 'delete-to-line-start', 'delete-to-word-start'] as $command) {
        expect(($this->can)($command))->toBeFalse();
    }
});

it('deletes only whole lines while those are selected', function () {
    new TextBrowser($this->workspace, $this->tab)->switchFullEdit();

    expect(($this->can)('delete-word'))->toBeFalse()
        ->and(($this->can)('delete-to-line-end'))->toBeFalse()
        ->and(($this->can)('delete-line'))->toBeTrue()
        ->and(($this->can)('delete'))->toBeTrue();
});

it('takes the place of the standard items of an Edit menu', function () {
    expect(array_filter(array_column($this->commands->all(), 'replaces', 'id')))->toBe([
        'text.undo' => 'standard.undo', 'text.redo' => 'standard.redo', 'text.cut' => 'standard.cut',
        'text.copy' => 'standard.copy', 'text.paste' => 'standard.paste',
    ])->and($this->commands->replacing('standard.undo'))->toBeInstanceOf(Command::class)
        ->and($this->commands->replacing('standard.select-all'))->toBeNull();

    $this->workspace->home();
    expect($this->commands->replacing('standard.undo'))->toBeNull();
});

it('copies across to the side its name says, a section or a line', function (string $command, Side $from, array $rows) {
    $this->text->load(EditedPairs::aligned(['a|a', 'b1|b2', 'c1|c2']));
    $this->text->selection->place($from, 1);
    expect(($this->run)($command))->toBeTrue()->and(($this->rows)())->toBe($rows);
})->with([
    'a section to the left' => ['copy-to-left', Side::RIGHT, ['a|a', 'b2|b2', 'c2|c2']],
    'a section to the right' => ['copy-to-right', Side::LEFT, ['a|a', 'b1|b1', 'c1|c1']],
    'a line to the left' => ['copy-line-to-left', Side::RIGHT, ['a|a', 'b2|b2', 'c1|c2']],
    'a line to the right' => ['copy-line-to-right', Side::LEFT, ['a|a', 'b1|b1', 'c1|c2']],
    'a line to the other side' => ['copy-line-to-other', Side::RIGHT, ['a|a', 'b2|b2', 'c1|c2']],
]);

it('takes an indent out again', function () {
    $this->text->selection->place(Side::LEFT, 0, 0);
    ($this->run)('indent');
    expect(($this->rows)()[0])->not->toBe('one two|one two');

    ($this->run)('unindent');
    expect(($this->rows)()[0])->toBe('one two|one two');
});
