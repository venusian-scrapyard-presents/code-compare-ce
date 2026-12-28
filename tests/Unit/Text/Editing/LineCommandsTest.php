<?php

use App\Text\Editing\EditingAids;
use App\Text\Editing\Position;
use App\Text\Editing\StepName;
use App\Text\Side;
use Tests\Fixtures\EditedPairs;

it('adds an empty line above or below a line', function () {
    $editing = EditedPairs::aligned(['a|a', '  b|b', '~|x', 'c|c']);

    expect($editing->insertLineBefore(Side::LEFT, Position::inLine(1, 2)))->toEqual(Position::inLine(1))
        ->and(EditedPairs::rows($editing))->toBe(['a|a', '|~', '  b|b', '~|x', 'c|c'])
        ->and($editing->undoName())->toBe(StepName::INSERT_LINE_BEFORE)
        ->and($editing->insertLineAfter(Side::LEFT, Position::inLine(2, 1)))->toEqual(Position::inLine(3))
        ->and(EditedPairs::rows($editing))->toBe(['a|a', '|~', '  b|b', '|x', 'c|c'])
        ->and($editing->undoName())->toBe(StepName::INSERT_LINE_AFTER);
});

it('adds the line above an empty line in a row of its own', function () {
    $editing = EditedPairs::aligned(['|a']);
    $editing->insertLineBefore(Side::LEFT, Position::inLine(0));

    expect(EditedPairs::rows($editing))->toBe(['|~', '|a']);
});

it('adds an empty line after the last line and on a gap', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x']);
    $editing->insertLineAfter(Side::RIGHT, Position::inLine(1));

    expect($editing->comparison->right->toBytes())->toBe("a\nx\n");

    $caret = $editing->insertLineBefore(Side::LEFT, Position::onGap(1));

    expect(EditedPairs::rows($editing))->toBe(['a|a', '|x', '~|'])
        ->and($caret)->toEqual(Position::inLine(1));
});

it('indents and unindents the lines of selected rows, passing gaps and empty lines', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x', '|y', '  b|b', 'c|c']);

    expect($editing->indent(Side::LEFT, [0, 1, 2, 3]))->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe(["\ta|a", '~|x', '|y', "\t  b|b", 'c|c'])
        ->and($editing->undoName())->toBe(StepName::INDENT)
        ->and($editing->unindent(Side::LEFT, [0, 1, 2, 3, 4]))->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe(['a|a', '~|x', '|y', '  b|b', 'c|c'])
        ->and($editing->undoName())->toBe(StepName::UNINDENT)
        ->and($editing->unindent(Side::LEFT, [0, 4]))->toBeFalse();
});

it('indents with spaces when tabs are put in as spaces', function () {
    $editing = EditedPairs::aligned(['a|a', '      b|b'], aids: new EditingAids(tabInsertsSpaces: true, tabStop: 4));
    $editing->indent(Side::LEFT, [0]);
    $editing->unindent(Side::LEFT, [1]);

    expect(EditedPairs::rows($editing))->toBe(['    a|a', '  b|b']);
});

it('has no lines to change on gaps, and no rows past the end', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x']);

    expect($editing->indent(Side::LEFT, [1]))->toBeFalse()
        ->and($editing->indent(Side::LEFT, []))->toBeFalse()
        ->and($editing->deleteRows(Side::LEFT, [1]))->toEqual(Position::inLine(0))
        ->and($editing->canUndo())->toBeFalse()
        ->and(fn () => $editing->indent(Side::LEFT, [2]))->toThrow(OutOfRangeException::class);
});
