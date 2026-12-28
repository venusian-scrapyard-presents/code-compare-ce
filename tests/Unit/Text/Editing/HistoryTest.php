<?php

use App\Text\Editing\EditableComparison;
use App\Text\Editing\LineEdits;
use App\Text\Editing\Position;
use App\Text\Editing\Step;
use App\Text\Editing\StepName;
use App\Text\Line;
use App\Text\Side;
use Tests\Fixtures\EditedPairs;

/**
 * Type each character where the one before it ended.
 */
function typeInto(EditableComparison $editing, Side $side, Position $at, string $characters): Position
{
    foreach (mb_str_split($characters) as $character) {
        $at = $editing->insert($side, $at, $character);
    }

    return $at;
}

/**
 * Undo everything, and count the steps that took.
 */
function undoAll(EditableComparison $editing): int
{
    for ($steps = 0; $editing->canUndo(); $steps++) {
        $editing->undo();
    }

    return $steps;
}

it('undoes the latest action on either side, whichever it was', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b']);
    $editing->insert(Side::LEFT, Position::inLine(0, 1), '1');
    $editing->insert(Side::RIGHT, Position::inLine(1, 1), '2');
    $editing->undo();

    expect(EditedPairs::rows($editing))->toBe(['a1|a', 'b|b']);

    $editing->undo();

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'b|b'])
        ->and($editing->canUndo())->toBeFalse()
        ->and($editing->undo())->toBeNull();

    $editing->redo();
    $editing->redo();

    expect(EditedPairs::rows($editing))->toBe(['a1|a', 'b|b2'])
        ->and($editing->canRedo())->toBeFalse()
        ->and($editing->redo())->toBeNull();
});

// What makes one step

it('takes a run of typing as one step', function () {
    $editing = EditedPairs::aligned(['a|a', '~|b']);
    typeInto($editing, Side::LEFT, Position::onGap(1), 'héllo');

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'héllo|b'])
        ->and($editing->undoName())->toBe(StepName::INSERT)
        ->and(undoAll($editing))->toBe(1)
        ->and(EditedPairs::rows($editing))->toBe(['a|a', '~|b']);
});

it('takes a run of deleting characters and words as one step', function () {
    $editing = EditedPairs::aligned(['one two three|x', 'four|y']);
    $at = $editing->deleteBefore(Side::LEFT, Position::inLine(0, 7));
    $at = $editing->deleteAfter(Side::LEFT, $at);
    $at = $editing->deleteToWordStart(Side::LEFT, $at);
    $editing->deleteToWordStart(Side::LEFT, $at);

    expect($editing->comparison->left->line(0)->text)->toBe('three')
        ->and($editing->undoName())->toBe(StepName::DELETE)
        ->and(undoAll($editing))->toBe(1)
        ->and(EditedPairs::rows($editing))->toBe(['one two three|x', 'four|y']);
});

it('ends a run of typing', function (Closure $between) {
    $editing = EditedPairs::aligned(['a|a', 'b|b']);
    $at = typeInto($editing, Side::LEFT, Position::inLine(0, 1), '12');
    $at = $between($editing, $at) ?? $at;
    typeInto($editing, Side::LEFT, $at, '34');

    expect(undoAll($editing))->toBeGreaterThan(1)
        ->and(EditedPairs::rows($editing))->toBe(['a|a', 'b|b']);
})->with([
    'when the caret was moved, though it is back where it was' => [function (EditableComparison $editing) {
        $editing->endRun();
    }],
    'when typing goes on elsewhere' => [fn () => Position::inLine(0, 0)],
    'when something is deleted' => [fn (EditableComparison $editing, Position $at) => $editing->deleteBefore(Side::LEFT, $at)],
    'when the other side is edited' => [function (EditableComparison $editing) {
        $editing->insert(Side::RIGHT, Position::inLine(1), 'x');
    }],
    'on undo and redo' => [function (EditableComparison $editing) {
        $editing->undo();
        $editing->redo();
    }],
]);

it('starts a new run after an undo, not one that joins the step below', function () {
    $editing = EditedPairs::aligned(['a|a']);
    $at = typeInto($editing, Side::LEFT, Position::inLine(0, 1), '12');
    $editing->copy(Side::LEFT, [0]);
    $editing->undo();
    typeInto($editing, Side::LEFT, $at, '34');

    expect(undoAll($editing))->toBe(2);
});

it('goes on with a run past a command that did nothing', function () {
    $editing = EditedPairs::aligned(['a|a']);
    $at = typeInto($editing, Side::LEFT, Position::inLine(0, 1), '12');
    $editing->deleteAfter(Side::LEFT, $at);
    typeInto($editing, Side::LEFT, $at, '34');

    expect(undoAll($editing))->toBe(1);
});

it('gives each of these a step of its own, under its name', function (Closure $command, StepName $name) {
    $editing = EditedPairs::aligned(["\ta b|x", "\tc d|y", "\te f|z"]);
    $command($editing);
    $once = $editing->undoName();
    $command($editing);

    expect($once)->toBe($name)
        ->and(undoAll($editing))->toBe(2);
})->with([
    'Enter' => [fn (EditableComparison $editing) => $editing->breakLine(Side::LEFT, Position::inLine(1, 4)), StepName::INSERT_LINE_BREAK],
    'Paste' => [fn (EditableComparison $editing) => $editing->paste(Side::LEFT, Position::inLine(1, 4), 'p'), StepName::PASTE],
    'Cut' => [fn (EditableComparison $editing) => $editing->cut(Side::LEFT, Position::inLine(1), Position::inLine(1, 1)), StepName::CUT],
    'Delete Line' => [fn (EditableComparison $editing) => $editing->deleteLine(Side::LEFT, Position::inLine(0)), StepName::DELETE_LINE],
    'Delete to Start of Line' => [fn (EditableComparison $editing) => $editing->deleteToLineStart(Side::LEFT, Position::inLine(1, 1)), StepName::DELETE_LINE_BEGIN],
    'Insert Line Before' => [fn (EditableComparison $editing) => $editing->insertLineBefore(Side::LEFT, Position::inLine(1)), StepName::INSERT_LINE_BEFORE],
    'Insert Line After' => [fn (EditableComparison $editing) => $editing->insertLineAfter(Side::LEFT, Position::inLine(1)), StepName::INSERT_LINE_AFTER],
    'Indent' => [fn (EditableComparison $editing) => $editing->indent(Side::LEFT, [0, 1]), StepName::INDENT],
    'typing several lines' => [fn (EditableComparison $editing) => $editing->insert(Side::LEFT, Position::inLine(1, 4), "p\nq"), StepName::INSERT],
    'deleting a selection' => [fn (EditableComparison $editing) => $editing->delete(Side::LEFT, Position::inLine(1), Position::inLine(1, 1)), StepName::DELETE],
]);

it('gives Unindent, Delete to End of Line and Copy to Side a step of their own', function () {
    $editing = EditedPairs::aligned(["\t\ta b|x", 'c|y']);
    $editing->unindent(Side::LEFT, [0]);
    $editing->unindent(Side::LEFT, [0]);
    $editing->deleteToLineEnd(Side::LEFT, Position::inLine(0, 1));
    $editing->deleteToLineEnd(Side::LEFT, Position::inLine(0, 0));
    $editing->copy(Side::LEFT, [0]);
    $editing->copy(Side::LEFT, [1]);

    expect($editing->undoName())->toBe(StepName::COPY_TO_SIDE)
        ->and(undoAll($editing))->toBe(6);
});

it('goes on with the typing that replaced a selection', function () {
    $editing = EditedPairs::aligned(['abc|abc']);
    $at = $editing->insert(Side::LEFT, Position::inLine(0), 'x', Position::inLine(0, 3));
    typeInto($editing, Side::LEFT, $at, 'yz');

    expect(EditedPairs::rows($editing))->toBe(['xyz|abc'])
        ->and(undoAll($editing))->toBe(1);
});

// Redo

it('discards what could be redone when a new edit is made', function () {
    $editing = EditedPairs::aligned(['a|a']);
    $editing->insert(Side::LEFT, Position::inLine(0), '1');
    $editing->undo();

    expect($editing->redoName())->toBe(StepName::INSERT);

    $editing->insert(Side::RIGHT, Position::inLine(0), '2');

    expect($editing->canRedo())->toBeFalse()
        ->and($editing->redoName())->toBeNull();
});

it('keeps what can be redone when a command changes nothing', function () {
    $editing = EditedPairs::aligned(['a|a']);
    $editing->insert(Side::LEFT, Position::inLine(0), '1');
    $editing->undo();
    $editing->copy(Side::LEFT, [0]);
    $editing->deleteBefore(Side::LEFT, Position::inLine(0));

    expect($editing->canRedo())->toBeTrue();
});

// The caller's value

it('gives the value attached to a step back on undo and redo', function () {
    $editing = EditedPairs::aligned(['a|a']);
    $before = (object) ['caret' => 1, 'scroll' => 40];
    $editing->breakLine(Side::LEFT, Position::inLine(0, 1));
    $editing->attach($before, 'after');

    expect($editing->undo())->toBe($before)
        ->and($editing->redo())->toBe('after')
        ->and($editing->undo())->toBe($before);
});

it('keeps the first value before and the last value after for a merged step', function () {
    $editing = EditedPairs::aligned(['a|a']);
    $at = Position::inLine(0, 1);

    foreach (['1', '2', '3'] as $index => $character) {
        $at = $editing->insert(Side::LEFT, $at, $character);
        $editing->attach("before {$index}", "after {$index}");
    }

    expect($editing->undo())->toBe('before 0')
        ->and($editing->redo())->toBe('after 2');
});

it('attaches nothing to an older step when the last command changed nothing', function () {
    $editing = EditedPairs::aligned(['a|a']);
    $editing->insert(Side::LEFT, Position::inLine(0), '1');
    $editing->attach('first', 'second');
    $editing->deleteBefore(Side::LEFT, Position::inLine(0));
    $editing->attach('wrong', 'wrong');

    expect($editing->undo())->toBe('first');

    $editing->attach('wrong', 'wrong');

    expect($editing->redo())->toBe('second');
});

it('keeps a run of typing in one line as one change', function () {
    $comparison = EditedPairs::aligned(['a|a', '~|b', 'c|c'])->comparison;
    $step = new Step(StepName::INSERT, Side::LEFT, [0, 0]);
    $at = Position::onGap(1);

    foreach (['x', 'y', 'z'] as $revision => $character) {
        $insertion = new LineEdits($comparison)->insert(Side::LEFT, $at, [new Line($character)]);
        $insertion->change->apply($comparison);
        $step->add($insertion->change, [$revision + 1, 0]);
        $at = $insertion->caret;
    }

    expect($step->changes)->toHaveCount(1)
        ->and($step->revisionsAfter)->toBe([3, 0])
        ->and($comparison->left->toBytes())->toBe("a\nxyz\nc");

    $step->changes[0]->revert($comparison);

    expect($comparison->left->toBytes())->toBe("a\nc")
        ->and($comparison->row(1)->has(Side::LEFT))->toBeFalse();
});
