<?php

use App\Text\Alignment\AlignmentMode;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\PendingAlignment;
use App\Text\Editing\Position;
use App\Text\Editing\StepName;
use App\Text\RowRange;
use App\Text\Settings;
use App\Text\Side;
use Tests\Fixtures\EditedPairs;

/**
 * Take an alignment to a worker and its result back, as far as the data goes.
 */
function crossing(PendingAlignment $pending): mixed
{
    return unserialize(serialize(unserialize(serialize($pending))->find()));
}

it('puts a paste in at once and aligns its rows afterwards, in the same step', function () {
    $rows = ['a();|a();', '~|one();', '~|two();', '~|three();', 'b();|b();'];
    $editing = EditedPairs::aligned($rows);
    $caret = $editing->paste(Side::LEFT, Position::inLine(0, 4), "\ntwo();\nthree();");

    expect($caret)->toEqual(Position::inLine(2, 8))
        ->and(EditedPairs::rows($editing))->toBe(['a();|a();', 'two();|one();', 'three();|two();', '~|three();', 'b();|b();']);

    $pending = $editing->pasteAlignment();

    expect($pending->range)->toEqual(new RowRange(0, 4))
        ->and($editing->apply(crossing($pending)))->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe(['a();|a();', '~|one();', 'two();|two();', 'three();|three();', 'b();|b();'])
        ->and(EditedPairs::fault($editing))->toBeNull()
        ->and($editing->undoName())->toBe(StepName::PASTE);

    $editing->undo();

    expect(EditedPairs::rows($editing))->toBe($rows)
        ->and($editing->canUndo())->toBeFalse();

    $editing->redo();

    expect(EditedPairs::rows($editing))->toBe(['a();|a();', '~|one();', 'two();|two();', 'three();|three();', 'b();|b();']);
});

it('takes in the rows from the start to the end of the pasted text and the gaps below it', function (array $rows, Position $at, string $text, ?RowRange $range) {
    $editing = EditedPairs::aligned($rows);
    $editing->paste(Side::LEFT, $at, $text);

    expect($editing->pasteAlignment()?->range)->toEqual($range);
})->with([
    'whole lines before a line, which is not pasted' => [['a|a', '~|x', '~|y', 'b|b'], Position::inLine(1), "x\n", new RowRange(1, 2)],
    'on a gap' => [['a|a', '~|x', '~|y', 'b|b'], Position::onGap(2), "x\n", new RowRange(1, 2)],
    'in the middle of a line, whose end is on the last row' => [['ab|a', 'c|c'], Position::inLine(0, 1), "1\n2", new RowRange(0, 2)],
    'within a line, with a gap below it' => [['a|a', '~|x', 'b|b'], Position::inLine(0, 1), '1', new RowRange(0, 2)],
    'within a line, where there is nothing to align' => [['a|a', 'b|b'], Position::inLine(0, 1), '1', null],
]);

it('leaves the pasted text as it is when nobody aligns it', function () {
    $editing = EditedPairs::aligned(['a|a', '~|one', '~|two']);
    $editing->paste(Side::LEFT, Position::inLine(0, 1), "\ntwo");
    $editing->undo();

    expect(EditedPairs::rows($editing))->toBe(['a|a', '~|one', '~|two'])
        ->and($editing->pasteAlignment())->toBeNull();
});

it('refuses a result for rows that have changed since', function (Closure $meanwhile) {
    $editing = EditedPairs::aligned(['a();|a();', '~|one();', '~|two();', 'b();|b();']);
    $editing->paste(Side::LEFT, Position::inLine(0, 4), "\ntwo();");
    $found = $editing->pasteAlignment()->find();
    $meanwhile($editing);
    $before = EditedPairs::snapshot($editing);

    expect($editing->apply($found))->toBeFalse()
        ->and(EditedPairs::snapshot($editing))->toBe($before)
        ->and($editing->pasteAlignment())->toBeNull();
})->with([
    'typing' => [fn (EditableComparison $editing) => $editing->insert(Side::RIGHT, Position::inLine(0), 'x')],
    'undo' => [fn (EditableComparison $editing) => $editing->undo()],
    'undo and redo' => [function (EditableComparison $editing) {
        $editing->undo();
        $editing->redo();
    }],
    'recompare' => [fn (EditableComparison $editing) => $editing->apply($editing->recomparison()->find())],
]);

it('gives the value after a paste again once its rows are aligned', function () {
    $editing = EditedPairs::aligned(['a();|a();', '~|one();', '~|two();']);
    $editing->paste(Side::LEFT, Position::inLine(0, 4), "\ntwo();");
    $editing->attach('before', 'after');
    $editing->apply($editing->pasteAlignment()->find());
    $editing->attach('not this', 'after, aligned');

    expect($editing->undo())->toBe('before')
        ->and($editing->redo())->toBe('after, aligned');
});

it('has no alignment of a paste to offer once something else was done', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x']);

    expect($editing->pasteAlignment())->toBeNull();

    $editing->paste(Side::LEFT, Position::inLine(0, 1), "\n1");
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');

    expect($editing->pasteAlignment())->toBeNull();
});

// Recompare

it('aligns the whole pair again, keeping edits and clearing the history', function () {
    $editing = EditedPairs::aligned(['a();|a();', 'b();|x();', 'c();|b();', '~|c();']);
    $editing->insert(Side::LEFT, Position::inLine(0, 4), '//');
    $states = EditedPairs::snapshot($editing)['states'];

    expect($editing->apply(crossing($editing->recomparison())))->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe(['a();//|a();', '~|x();', 'b();|b();', 'c();|c();'])
        ->and($editing->canUndo())->toBeFalse()
        ->and($editing->canRedo())->toBeFalse()
        ->and($editing->isModified(Side::LEFT))->toBeTrue()
        ->and($editing->isModified(Side::RIGHT))->toBeFalse()
        ->and(EditedPairs::snapshot($editing)['states'])->toBe($states);

    $editing->deleteLine(Side::RIGHT, Position::inLine(1));

    expect(EditedPairs::rows($editing))->toBe(['a();//|a();', 'b();|b();', 'c();|c();']);
});

it('applies changed settings', function () {
    $editing = EditedPairs::of("a();\n  b();\nc();", "a();\nb();\nx();\nc();");
    $settings = new Settings(alignment: AlignmentMode::UNALIGNED, compareLineEndings: true);
    $editing->apply($editing->recomparison($settings)->find());

    expect($editing->comparison->settings)->toEqual($settings)
        ->and(EditedPairs::rows($editing))->toBe(['a();|a();', '  b();|b();', 'c();|x();', '~|c();']);
});

it('refuses a recomparison of text that was edited since', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|x']);
    $found = $editing->recomparison()->find();
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');

    expect($editing->apply($found))->toBeFalse()
        ->and($editing->canUndo())->toBeTrue();
});
