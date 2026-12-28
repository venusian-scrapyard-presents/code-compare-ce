<?php

use App\Gigs\AlignText;
use App\Gigs\ReadPair;
use App\Gigs\RecoverPair;
use App\Gigs\ReloadSide;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Sessions\TextFilter;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\PendingAlignment;
use App\Text\Editing\PendingReload;
use App\Text\Editing\StepName;
use App\Text\Recovery\RecoverySource;
use App\Text\Saving\PairSource;
use App\Text\Side;
use App\Workspace\TextBrowser;
use App\Workspace\TextEditor;
use App\Workspace\TextReader;
use App\Workspace\TextWork;
use App\Workspace\Workspace;
use Tests\Fixtures\AnsweredQuestions;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\GigPool;
use Tests\Fixtures\HeldClipboard;
use Tests\Fixtures\StoredApp;
use Tests\Fixtures\TurnedLoop;

beforeEach(function () {
    $this->app = StoredApp::boot();
    $this->files = new ByteFiles;
    $this->workspace = new Workspace(new Sessions, new AppSettings);
    $this->clipboard = new HeldClipboard;
    $this->questions = new AnsweredQuestions;
    $this->open = function (array|EditableComparison $rows): void {
        $this->tab = $this->workspace->start(Session::text('/left.txt', '/right.txt'));
        $this->text = $this->tab->content;
        $this->text->load(is_array($rows) ? EditedPairs::aligned($rows) : $rows);
        $this->text->begin();
        $this->text->finish();
        $this->text->see(5.0, 100.0);
        $this->editor = new TextEditor($this->workspace, $this->tab, $this->clipboard, $this->questions);
        $this->browser = new TextBrowser($this->workspace, $this->tab);
    };
    $this->rows = fn () => EditedPairs::rows($this->text->editing);
    $this->caret = fn () => [$this->text->selection->side, $this->text->selection->row, $this->text->selection->offset];
    $this->place = fn (Side $side, int $row, int $offset = 0) => $this->text->selection->place($side, $row, $offset);
    $this->show = fn (TextFilter $filter) => $this->workspace->changeSession(
        $this->tab,
        $this->text->session->with($this->text->session->settings->with(filter: $filter)),
    );
});

afterEach(function () {
    $this->files->remove();
    StoredApp::end($this);
});

it('types at the caret, which goes along, and compares the row again', function () {
    ($this->open)(['a|a', 'b|b1', 'c|c']);
    ($this->place)(Side::LEFT, 1, 1);
    expect($this->text->sections)->toBe([1, 0]);

    $this->editor->type('1');
    expect(($this->rows)())->toBe(['a|a', 'b1|b1', 'c|c'])
        ->and(($this->caret)())->toBe([Side::LEFT, 1, 2])
        ->and($this->text->sections)->toBe([0, 0]);

    $this->editor->type('é');
    expect(($this->caret)())->toBe([Side::LEFT, 1, 4])
        ->and($this->text->sections)->toBe([1, 0]);
});

it('takes back a run of typing at once, and starts another when the caret was moved', function () {
    ($this->open)(['ab|ab']);
    ($this->place)(Side::LEFT, 0, 1);
    $this->editor->type('x');
    $this->editor->type('y');
    $this->browser->left();
    $this->browser->right();
    $this->editor->type('z');

    $this->editor->undo();
    expect(($this->rows)())->toBe(['axyb|ab'])->and(($this->caret)())->toBe([Side::LEFT, 0, 3]);

    $this->editor->undo();
    expect(($this->rows)())->toBe(['ab|ab'])->and(($this->caret)())->toBe([Side::LEFT, 0, 1]);

    $this->editor->redo();
    $this->editor->redo();
    expect(($this->rows)())->toBe(['axyzb|ab'])->and(($this->caret)())->toBe([Side::LEFT, 0, 4]);
});

it('begins a run anew after going over to the other side and back', function () {
    ($this->open)(['ab|ab']);
    ($this->place)(Side::LEFT, 0, 2);
    $this->editor->type('x');
    $this->browser->goTo(Side::RIGHT);
    $this->browser->goTo(Side::LEFT);
    ($this->place)(Side::LEFT, 0, 3);
    $this->editor->type('y');
    $this->editor->undo();

    expect(($this->rows)())->toBe(['abx|ab']);
});

it('types over what is selected, characters or whole rows', function () {
    ($this->open)(['one two|one two', 'b|b', 'c|c', 'd|d']);
    $this->text->selection->select(Side::RIGHT, 0, 4, 0, 7);
    $this->editor->type('2');
    expect(($this->rows)()[0])->toBe('one two|one 2');

    // Two whole rows become one line, and its ending stays.
    $this->text->selection->selectRows(Side::LEFT, [1, 2]);
    $this->editor->type('x');
    expect(($this->rows)())->toBe(['one two|one 2', 'x|b', '~|c', 'd|d'])
        ->and(($this->caret)())->toBe([Side::LEFT, 1, 1]);
});

it('breaks a line with its indentation, and puts in tabs', function () {
    ($this->open)(["\tab|\tab", 'c|c']);
    ($this->place)(Side::LEFT, 0, 2);
    $this->editor->newLine();
    expect(($this->rows)())->toBe(["\ta|\tab", "\tb|~", 'c|c'])
        ->and(($this->caret)())->toBe([Side::LEFT, 1, 1]);

    $this->editor->tab();
    expect(($this->rows)()[1])->toBe("\t\tb|~");
});

it('deletes by characters, words and to the ends of a line', function (string $command, int $offset, string $line) {
    ($this->open)(['one two three|x']);
    ($this->place)(Side::LEFT, 0, $offset);
    $this->editor->{$command}();

    expect(($this->rows)())->toBe(["{$line}|x"]);
})->with([
    ['deleteBackward', 5, 'one wo three'],
    ['deleteForward', 5, 'one to three'],
    ['deleteToWordStart', 7, 'one  three'],
    ['deleteToWordEnd', 4, 'one  three'],
    ['deleteToLineStart', 4, 'two three'],
    ['deleteToLineEnd', 3, 'one'],
    ['deleteWord', 5, 'one  three'],
]);

it('takes out the selection with any of the deleting keys', function (string $command) {
    ($this->open)(['one two|x', 'b|b']);
    $this->text->selection->select(Side::LEFT, 0, 3, 0, 7);
    $this->editor->{$command}();

    expect(($this->rows)())->toBe(['one|x', 'b|b'])
        ->and($this->text->editing->undoName())->toBe(StepName::DELETE);
})->with(['deleteBackward', 'deleteForward', 'deleteToWordStart', 'deleteToLineEnd', 'delete']);

it('joins lines and takes whole ones out', function () {
    ($this->open)(['a|a', 'b|b', 'c|c']);
    ($this->place)(Side::LEFT, 1, 0);
    $this->editor->deleteBackward();
    expect(($this->rows)())->toBe(['ab|a', '~|b', 'c|c'])
        ->and(($this->caret)())->toBe([Side::LEFT, 0, 1]);

    ($this->place)(Side::RIGHT, 1, 1);
    $this->editor->deleteLine();
    expect(($this->rows)())->toBe(['ab|a', 'c|c']);

    // A section that is selected and deleted leaves gaps.
    $this->text->selection->selectRows(Side::LEFT, [0]);
    $this->editor->delete();
    expect(($this->rows)())->toBe(['~|a', 'c|c']);
});

it('puts empty lines in above and below', function () {
    ($this->open)(['a|a', 'b|b']);
    ($this->place)(Side::LEFT, 0, 1);
    $this->editor->insertLineAfter();
    expect(($this->rows)())->toBe(['a|a', '|~', 'b|b'])->and(($this->caret)())->toBe([Side::LEFT, 1, 0]);

    ($this->place)(Side::LEFT, 0, 1);
    $this->editor->insertLineBefore();
    expect(($this->rows)())->toBe(['|~', 'a|a', '|~', 'b|b'])->and(($this->caret)())->toBe([Side::LEFT, 0, 0]);
});

it('indents the lines that are selected, which stay selected, or the line of the caret', function () {
    ($this->open)(['ab|x', 'cd|x', 'ef|x']);
    $this->text->selection->select(Side::LEFT, 0, 0, 1, 1);
    $this->editor->tab();
    expect(($this->rows)())->toBe(["\tab|x", "\tcd|x", 'ef|x'])
        ->and($this->text->selection->ends())->toBe([[0, 0], [1, 2]])
        ->and($this->text->selection->row)->toBe(1);

    $this->editor->unindent();
    expect(($this->rows)())->toBe(['ab|x', 'cd|x', 'ef|x'])
        ->and($this->text->selection->ends())->toBe([[0, 0], [1, 1]]);

    ($this->place)(Side::LEFT, 2, 1);
    $this->editor->indent();
    expect(($this->rows)()[2])->toBe("\tef|x")->and(($this->caret)())->toBe([Side::LEFT, 2, 2]);

    $this->text->selection->selectRows(Side::LEFT, [0, 1]);
    $this->editor->indent();
    expect($this->text->selection->rows($this->text->rows))->toBe([0, 1]);
});

it('copies, cuts and pastes characters', function () {
    ($this->open)(['one two|x']);
    $this->text->selection->select(Side::LEFT, 0, 0, 0, 4);
    $this->editor->copy();
    expect($this->clipboard->text)->toBe('one ')->and($this->text->editing->canUndo())->toBeFalse();

    $this->editor->cut();
    expect(($this->rows)())->toBe(['two|x'])->and($this->text->editing->undoName())->toBe(StepName::CUT);

    ($this->place)(Side::LEFT, 0, 3);
    $this->editor->paste();
    expect(($this->rows)())->toBe(['twoone |x'])
        ->and(($this->caret)())->toBe([Side::LEFT, 0, 7])
        ->and($this->text->wanted)->toBeNull();
});

it('leaves the text when the clipboard takes nothing, and says so when there is nothing on it', function () {
    ($this->open)(['one|x']);
    $this->clipboard->takes = false;
    $this->text->selection->select(Side::LEFT, 0, 0, 0, 3);
    $this->editor->cut();
    expect(($this->rows)())->toBe(['one|x'])->and($this->text->notice)->toBe('The clipboard did not take the text.');

    $this->editor->paste();
    expect(($this->rows)())->toBe(['one|x'])->and($this->text->notice)->toBe('There is no text on the clipboard.');
});

it('cuts and pastes whole rows with their endings', function () {
    ($this->open)(['a|a', 'b|b', 'c|c', 'd|d']);
    $this->text->selection->selectRows(Side::LEFT, [1, 2]);
    $this->editor->cut();
    expect($this->clipboard->text)->toBe("b\nc\n")->and(($this->rows)())->toBe(['a|a', '~|b', '~|c', 'd|d']);

    // Rows that are pasted over go as whole lines.
    $this->text->selection->selectRows(Side::RIGHT, [0]);
    $this->editor->paste();
    expect($this->text->editing->comparison->right->toBytes())->toBe("b\nc\nb\nc\nd");
});

it('has a paste aligned away from the window, holds what is typed meanwhile, and undoes it at once', function () {
    ($this->open)(EditedPairs::of("a\nz\n", "a\none\ntwo\nthree\nz\n"));
    $loop = TurnedLoop::make();
    $pool = new GigPool($loop);
    $pool->holds = true;
    $reader = new TextReader(
        $this->workspace, $pool, $loop,
        fn (PairSource $source) => new ReadPair($source),
        fn (PendingAlignment $lines) => new AlignText($lines),
        fn (PendingReload $reload) => new ReloadSide($reload),
        fn (RecoverySource $source) => new RecoverPair($source),
    );
    $reader->follow($this->tab);
    $before = ($this->rows)();

    // It goes in from the first gap down, one line out of step.
    ($this->place)(Side::LEFT, 1, 0);
    $this->clipboard->text = "zero\none\ntwo\n";
    $this->editor->paste();
    $this->workspace->touch($this->tab);
    expect($this->text->doing)->toBe(TextWork::ALIGN_PASTE)
        ->and($this->text->editing->comparison->left->toBytes())->toBe("a\nzero\none\ntwo\nz\n");

    $this->editor->type('!');
    expect($this->text->editing->comparison->left->toBytes())->toBe("a\nzero\none\ntwo\nz\n");

    $pool->release();
    $loop->turns(3);
    expect(($this->rows)())->toContain('one|one', 'two|two')
        ->and($this->text->editing->comparison->left->toBytes())->toBe("a\nzero\none\ntwo\n!z\n")
        ->and($this->text->isBusy())->toBeFalse();

    $this->editor->undo();
    $this->editor->undo();
    expect(($this->rows)())->toBe($before)
        ->and($this->text->editing->canUndo())->toBeFalse();
});

it('copies the section across, and the caret goes to its first row', function () {
    ($this->open)(['a|a', 'b1|b2', 'c1|c2', 'd|d', 'only|~', 'e|e']);
    ($this->place)(Side::LEFT, 2, 1);
    $this->editor->copyAcross(Side::LEFT);
    expect(($this->rows)())->toBe(['a|a', 'b1|b1', 'c1|c1', 'd|d', 'only|~', 'e|e'])
        ->and(($this->caret)())->toBe([Side::LEFT, 1, 0])
        ->and($this->text->editing->undoName())->toBe(StepName::COPY_TO_SIDE);

    // From the side with the gap the line goes away, and the row with it.
    $this->text->selection->place(Side::RIGHT, 4);
    $this->editor->copyAcross(Side::RIGHT);
    expect(($this->rows)())->toBe(['a|a', 'b1|b1', 'c1|c1', 'd|d', 'e|e'])
        ->and(($this->caret)())->toBe([Side::RIGHT, 4, 0]);

    $this->editor->undo();
    $this->editor->undo();
    expect(($this->rows)()[1])->toBe('b1|b2')->and(($this->caret)())->toBe([Side::LEFT, 2, 1]);
});

it('copies the selected rows, or only the row of the caret', function () {
    ($this->open)(['a1|a2', 'b1|b2', 'c1|c2']);
    $this->text->selection->select(Side::RIGHT, 1, 1, 2, 1);
    $this->editor->copyAcross(Side::RIGHT);
    expect(($this->rows)())->toBe(['a1|a2', 'b2|b2', 'c2|c2']);

    ($this->place)(Side::LEFT, 0);
    $this->editor->copyLineAcross(Side::LEFT);
    expect(($this->rows)())->toBe(['a1|a1', 'b2|b2', 'c2|c2']);
});

it('copies what a button in the gutter stands for', function () {
    ($this->open)(['a|a', 'b1|b2', 'c|c', 'd1|d2']);
    expect($this->editor->pressButton(Side::RIGHT, 2))->toBeFalse()
        ->and($this->editor->pressButton(Side::RIGHT, 3))->toBeTrue()
        ->and(($this->rows)())->toBe(['a|a', 'b1|b2', 'c|c', 'd2|d2'])
        ->and($this->text->selection->row)->toBe(3);
});

it('copies only rows that are shown, and says when one that differs was left out', function () {
    ($this->open)(['a1|a2', 'b|b', 'c1|c2']);
    ($this->show)(TextFilter::SAME);
    $this->text->selection->selectRows(Side::LEFT, [1]);
    $this->editor->copyAcross(Side::LEFT);
    expect($this->text->notice)->toBe('The right side has the same there already.');

    ($this->open)(['a1|a2', 'b  b|b b', 'c1|c2']);
    $settings = $this->text->session->settings;
    $this->workspace->changeSession($this->tab, $this->text->session->with($settings->with(
        filter: TextFilter::DIFFERENCES,
        comparison: $settings->comparison->with(ignoreUnimportant: true),
    )));
    $this->text->selection->selectRows(Side::LEFT, [0, 2]);
    $this->editor->copyAcross(Side::LEFT);
    expect(($this->rows)())->toBe(['a1|a1', 'b  b|b b', 'c1|c1'])
        ->and($this->text->notice)->toBe('One hidden line that differs was not copied.');
});

it('does not touch lines a filter hides in the middle of selected characters', function () {
    ($this->open)(['a1|a2', 'b|b', 'c1|c2']);
    ($this->show)(TextFilter::DIFFERENCES);
    $this->text->selection->select(Side::LEFT, 0, 1, 2, 1);
    $this->editor->type('x');
    $this->editor->delete();
    $this->editor->cut();

    expect(($this->rows)())->toBe(['a1|a2', 'b|b', 'c1|c2'])
        ->and($this->text->notice)->toContain('hidden lines')
        ->and($this->clipboard->text)->toBeNull();

    $this->editor->copy();
    expect($this->clipboard->text)->toBe("1\nc");
});

it('says why a side cannot be edited', function () {
    ($this->open)(['a1|a2']);
    $this->text->editing->allowEditing(Side::RIGHT, false);
    ($this->place)(Side::RIGHT, 0);
    $this->editor->type('x');
    expect(($this->rows)())->toBe(['a1|a2'])
        ->and($this->text->notice)->toContain('cannot be edited')
        ->and($this->text->buttons()->at(Side::LEFT, 0))->toBeNull();

    $this->editor->copyAcross(Side::LEFT);
    expect(($this->rows)())->toBe(['a1|a2'])->and($this->text->notice)->toContain('cannot be edited');

    $this->browser->goTo(Side::LEFT);
    expect($this->text->notice)->toBeNull();
});

it('asks once before a binary file is edited, and then does it', function () {
    $left = $this->files->write("a\x01\x02\x03\n", 'left.bin');
    $right = $this->files->write("c\n", 'right.txt');
    ($this->open)(new EditableComparison(new PairSource($left, $right)->read()));
    ($this->place)(Side::LEFT, 0, 0);

    $this->questions->answers = ['Cancel', 'Edit'];
    $this->editor->type('x');
    expect($this->text->editing->canUndo())->toBeFalse();

    $this->editor->type('x');
    $this->editor->type('y');
    expect($this->text->editing->comparison->left->toBytes())->toBe("xya\x01\x02\x03\n")
        ->and($this->questions->asked)->toHaveCount(2);
});

it('types nothing while whole lines are selected, and deletes them', function () {
    ($this->open)(['a|a', 'b|b']);
    $this->browser->switchFullEdit();
    $this->editor->type('x');
    $this->editor->newLine();
    $this->editor->tab();
    expect(($this->rows)())->toBe(['a|a', 'b|b']);

    $this->editor->deleteBackward();
    expect(($this->rows)())->toBe(['~|a', 'b|b']);
});

it('comes back to where the text was scrolled to', function () {
    ($this->open)([...array_fill(0, 50, 'a|a'), 'b1|b2', ...array_fill(0, 50, 'c|c')]);
    ($this->place)(Side::LEFT, 50);
    $this->text->viewport->scrollTo(48.0);
    $this->editor->copyAcross(Side::LEFT);
    $this->browser->documentStart();
    expect($this->text->viewport->top)->toBe(0.0);

    $this->editor->undo();
    expect($this->text->viewport->top)->toBe(48.0)->and($this->text->selection->row)->toBe(50);
});

it('takes the caret to the nearest row above when a filter hides the one that was edited', function () {
    ($this->open)(['a1|a2', 'b|b', 'c|c1', 'd|d']);
    ($this->show)(TextFilter::DIFFERENCES);
    ($this->place)(Side::LEFT, 2, 1);
    $this->editor->type('1');

    expect($this->text->rows->rows())->toBe([0])->and($this->text->selection->row)->toBe(0);

    $this->editor->undo();
    expect($this->text->rows->rows())->toBe([0, 2])->and(($this->caret)())->toBe([Side::LEFT, 2, 1]);
});

it('keeps a bar open that rows were put in above', function () {
    ($this->open)(['a1|a2', 'b|b', 'c1|c2', 'd|d', 'e|e', 'f1|f2']);
    ($this->show)(TextFilter::DIFFERENCES);
    $this->text->toggleBar(3);
    ($this->place)(Side::LEFT, 0, 2);
    $this->editor->newLine();

    expect(($this->rows)())->toBe(['a1|a2', '|~', 'b|b', 'c1|c2', 'd|d', 'e|e', 'f1|f2'])
        ->and($this->text->rows->has(4))->toBeTrue();
});
