<?php

use App\Text\Editing\EditingAids;
use App\Text\Editing\Position;
use App\Text\Editing\StepName;
use App\Text\Side;
use Tests\Fixtures\EditedPairs;

// The table "Typing and the alignment"

it('leaves a gap where a line with a line opposite is deleted', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b', 'c|c']);
    $caret = $editing->deleteLine(Side::LEFT, Position::inLine(1, 1));

    expect(EditedPairs::rows($editing))->toBe(['a|a', '~|b', 'c|c'])
        ->and($caret)->toEqual(Position::inLine(1))
        ->and(EditedPairs::fault($editing))->toBeNull();
});

it('takes the row away with an orphan line', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|~', 'c|c']);
    $editing->deleteLine(Side::LEFT, Position::inLine(1));

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'c|c']);
});

it('moves the text to the upper row when two lines are joined', function (array $rows, array $after) {
    $editing = EditedPairs::aligned($rows);
    $caret = $editing->deleteBefore(Side::LEFT, Position::inLine(1));

    expect(EditedPairs::rows($editing))->toBe($after)
        ->and($caret)->toEqual(Position::inLine(0, 1));
})->with([
    'the lower with a line opposite' => [['a|a', 'b|b', 'c|c'], ['ab|a', '~|b', 'c|c']],
    'the lower an orphan' => [['a|a', 'b|~', 'c|c'], ['ab|a', 'c|c']],
    'with gaps between' => [['a|a', '~|x', 'b|b'], ['ab|a', '~|x', '~|b']],
]);

// Ranges

it('deletes a stretch over several lines', function () {
    $editing = EditedPairs::aligned(['one|one', 'two|two', 'three|~', 'four|four']);
    $caret = $editing->delete(Side::LEFT, Position::inLine(3, 2), Position::inLine(0, 1));

    expect(EditedPairs::rows($editing))->toBe(['our|one', '~|two', '~|four'])
        ->and($caret)->toEqual(Position::inLine(0, 1));
});

it('takes whole lines out without moving the line after them', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b', 'c|~', 'd|d']);
    $caret = $editing->delete(Side::LEFT, Position::inLine(1), Position::inLine(3));

    expect(EditedPairs::rows($editing))->toBe(['a|a', '~|b', 'd|d'])
        ->and($caret)->toEqual(Position::inLine(1));
});

it('reads a selection end on a gap as the line below for its start and the line above for its end', function () {
    $rows = ['ab|x', '~|y', '~|z', 'cd|w'];
    $fromGap = EditedPairs::aligned($rows);
    $fromGap->delete(Side::LEFT, Position::onGap(1), Position::inLine(1, 1));
    $toGap = EditedPairs::aligned($rows);
    $toGap->delete(Side::LEFT, Position::inLine(0, 1), Position::onGap(2));
    $within = EditedPairs::aligned($rows);

    expect(EditedPairs::rows($fromGap))->toBe(['ab|x', '~|y', '~|z', 'd|w'])
        ->and(EditedPairs::rows($toGap))->toBe(['a|x', '~|y', '~|z', 'cd|w'])
        ->and($within->delete(Side::LEFT, Position::onGap(1), Position::onGap(2)))->toEqual(Position::onGap(1))
        ->and($within->canUndo())->toBeFalse();
});

it('gives the text of a stretch, endings included', function () {
    $editing = EditedPairs::aligned(['ab|x', '~|y', 'cd|z', 'ef|w'], ending: "\r\n");

    expect($editing->text(Side::LEFT, Position::inLine(0, 1), Position::inLine(2, 1)))->toBe("b\r\ncd\r\ne")
        ->and($editing->text(Side::LEFT, Position::inLine(1, 2), Position::inLine(1)))->toBe('cd')
        ->and($editing->text(Side::LEFT, Position::onGap(1), Position::onGap(1)))->toBe('')
        ->and($editing->textOfRows(Side::LEFT, [0, 1, 3]))->toBe("ab\r\nef");
});

it('cuts under a name of its own', function () {
    $editing = EditedPairs::aligned(['abc|abc']);
    $editing->cut(Side::LEFT, Position::inLine(0, 1), Position::inLine(0, 2));

    expect(EditedPairs::rows($editing))->toBe(['ac|abc'])
        ->and($editing->undoName())->toBe(StepName::CUT);
});

// The end of a file

it('deletes the last line, and the one above becomes the last', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b']);
    $caret = $editing->deleteLine(Side::LEFT, Position::inLine(1));

    expect($editing->comparison->left->toBytes())->toBe('a')
        ->and($caret)->toEqual(Position::inLine(0));
});

it('leaves an empty line of the only line of a file, and nothing to do of an empty file', function () {
    $editing = EditedPairs::aligned(['a|a']);
    $editing->deleteLine(Side::LEFT, Position::inLine(0));

    expect(EditedPairs::rows($editing))->toBe(['|a']);

    $empty = EditedPairs::aligned(['|a', '~|b']);

    expect($empty->deleteLine(Side::LEFT, Position::inLine(0)))->toEqual(Position::inLine(0))
        ->and($empty->canUndo())->toBeFalse();
});

// Characters

it('deletes the character before or after the caret, as it is seen', function () {
    $editing = EditedPairs::aligned(["ae\u{301}😀b|x"]);

    expect($editing->deleteBefore(Side::LEFT, Position::inLine(0, 4)))->toEqual(Position::inLine(0, 1))
        ->and($editing->deleteAfter(Side::LEFT, Position::inLine(0, 1)))->toEqual(Position::inLine(0, 1))
        ->and(EditedPairs::rows($editing))->toBe(['ab|x']);
});

it('joins the next line when the end of a line is deleted', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b']);
    $editing->deleteAfter(Side::LEFT, Position::inLine(0, 1));

    expect(EditedPairs::rows($editing))->toBe(['ab|a', '~|b']);
});

it('has nothing to delete at the ends of a file or on a gap', function () {
    $editing = EditedPairs::aligned(['a|a', '~|b']);

    expect($editing->deleteBefore(Side::LEFT, Position::inLine(0)))->toEqual(Position::inLine(0))
        ->and($editing->deleteAfter(Side::LEFT, Position::inLine(0, 1)))->toEqual(Position::inLine(0, 1))
        ->and($editing->deleteBefore(Side::LEFT, Position::onGap(1)))->toEqual(Position::onGap(1))
        ->and($editing->deleteAfter(Side::LEFT, Position::onGap(1)))->toEqual(Position::onGap(1))
        ->and($editing->deleteLine(Side::LEFT, Position::onGap(1)))->toEqual(Position::onGap(1))
        ->and($editing->deleteWord(Side::LEFT, Position::onGap(1)))->toEqual(Position::onGap(1))
        ->and($editing->canUndo())->toBeFalse();
});

it('goes back to the indentation of a line above that has less', function () {
    $editing = EditedPairs::aligned(['if|x', '    a|x', '        |x', '        b|x']);

    expect($editing->deleteBefore(Side::LEFT, Position::inLine(3, 8)))->toEqual(Position::inLine(3, 4))
        ->and($editing->deleteBefore(Side::LEFT, Position::inLine(3, 4)))->toEqual(Position::inLine(3, 0))
        ->and($editing->comparison->left->line(3)->text)->toBe('b');
});

it('takes one character inside the leading whitespace, after other text, or with the aid off', function () {
    $rows = ['a|x', '    b  |x'];
    $editing = EditedPairs::aligned($rows);
    $editing->deleteBefore(Side::LEFT, Position::inLine(1, 3));
    $editing->deleteBefore(Side::LEFT, Position::inLine(1, 6));
    $without = EditedPairs::aligned($rows, aids: new EditingAids(backspaceUnindents: false));
    $without->deleteBefore(Side::LEFT, Position::inLine(1, 4));

    expect($editing->comparison->left->line(1)->text)->toBe('   b ')
        ->and($without->comparison->left->line(1)->text)->toBe('   b  ');
});

// Words and parts of a line

it('deletes words and parts of a line', function (string $command, int $offset, string $after, int $caret, StepName $name) {
    $editing = EditedPairs::aligned(['one two; x|x', 'y|y']);

    expect($editing->{$command}(Side::LEFT, Position::inLine(0, $offset)))->toEqual(Position::inLine(0, $caret))
        ->and($editing->comparison->left->line(0)->text)->toBe($after)
        ->and($editing->undoName())->toBe($name);
})->with([
    ['deleteWord', 5, 'one ; x', 4, StepName::DELETE],
    ['deleteToWordStart', 6, 'one o; x', 4, StepName::DELETE],
    ['deleteToWordStart', 4, 'two; x', 0, StepName::DELETE],
    ['deleteToWordEnd', 5, 'one t; x', 5, StepName::DELETE],
    ['deleteToWordEnd', 3, 'one; x', 3, StepName::DELETE],
    ['deleteToWordEnd', 10, 'one two; xy', 10, StepName::DELETE],
    ['deleteToLineStart', 4, 'two; x', 0, StepName::DELETE_LINE_BEGIN],
    ['deleteToLineEnd', 3, 'one', 3, StepName::DELETE_LINE_END],
]);

it('joins the line above when the start of a word is asked for at the start of a line', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b']);

    expect($editing->deleteToWordStart(Side::LEFT, Position::inLine(1)))->toEqual(Position::inLine(0, 1))
        ->and(EditedPairs::rows($editing))->toBe(['ab|a', '~|b']);
});

it('has no part of a line to delete at its ends', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b']);
    $editing->deleteToLineStart(Side::LEFT, Position::inLine(1));
    $editing->deleteToLineEnd(Side::LEFT, Position::inLine(0, 1));

    expect($editing->canUndo())->toBeFalse();
});

// Whole rows

it('deletes the lines of a section from one side', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|x', 'c|~', '~|y', 'd|d']);
    $section = $editing->comparison->sectionAt(2);
    $caret = $editing->deleteRows(Side::LEFT, $section->rows());

    expect(EditedPairs::rows($editing))->toBe(['a|a', '~|x', '~|y', 'd|d'])
        ->and($caret)->toEqual(Position::inLine(1))
        ->and($editing->undoName())->toBe(StepName::DELETE);

    $editing->undo();
    $editing->cutRows(Side::RIGHT, [0, 4]);

    expect(EditedPairs::rows($editing))->toBe(['a|~', 'b|x', 'c|~', '~|y', 'd|~'])
        ->and($editing->undoName())->toBe(StepName::CUT);
});
