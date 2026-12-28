<?php

use App\Text\ComparisonResult;
use App\Text\Editing\StepName;
use App\Text\LineResult;
use App\Text\ReadOnlyDocument;
use App\Text\Settings;
use App\Text\Side;
use Tests\Fixtures\EditedPairs;

it('follows the table of what happens to each row', function (array $rows, array $after) {
    $editing = EditedPairs::aligned($rows);

    expect($editing->copy(Side::LEFT, [1]))->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe($after)
        ->and($editing->comparison->result())->toBe(ComparisonResult::SAME)
        ->and($editing->undoName())->toBe(StepName::COPY_TO_SIDE)
        ->and($editing->undoName()->value)->toBe('Copy to Side')
        ->and(EditedPairs::fault($editing))->toBeNull();
})->with([
    'a line over a line' => [['a|a', 'b|x', 'c|c'], ['a|a', 'b|b', 'c|c']],
    'a line over a gap' => [['a|a', 'b|~', 'c|c'], ['a|a', 'b|b', 'c|c']],
    'a gap over a line, which deletes it and its row' => [['a|a', '~|x', 'c|c'], ['a|a', 'c|c']],
]);

it('copies a whole section, deletions included, as one step', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|x', 'c|~', '~|y', '~|z', 'd|d', 'e|f']);

    expect($editing->copySection(Side::LEFT, 3))->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe(['a|a', 'b|b', 'c|c', 'd|d', 'e|f'])
        ->and($editing->isModified(Side::RIGHT))->toBeTrue()
        ->and($editing->isModified(Side::LEFT))->toBeFalse();

    $editing->undo();

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'b|x', 'c|~', '~|y', '~|z', 'd|d', 'e|f'])
        ->and($editing->canUndo())->toBeFalse();
});

it('copies to the left as well', function () {
    $editing = EditedPairs::aligned(['b|x', 'c|~', '~|y']);
    $editing->copySection(Side::RIGHT, 0);

    expect(EditedPairs::rows($editing))->toBe(['x|x', 'y|y']);
});

it('ends the section at an unimportant difference when those are ignored', function () {
    $editing = EditedPairs::aligned(['b|x', '  c|c', 'd|y']);
    $editing->copySection(Side::LEFT, 0, ignoringUnimportant: true);

    expect(EditedPairs::rows($editing))->toBe(['b|b', '  c|c', 'd|y'])
        ->and($editing->copySection(Side::LEFT, 1, ignoringUnimportant: true))->toBeFalse();
});

it('copies the selected rows only, in separate groups and in any order', function () {
    $editing = EditedPairs::aligned(['a|1', 'b|2', '~|3', 'c|4', 'd|~']);
    $editing->copy(Side::LEFT, [4, 0, 2]);

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'b|2', 'c|4', 'd|d'])
        ->and(EditedPairs::fault($editing))->toBeNull();
});

it('leaves no step behind when the rows are the same already', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|x']);

    expect($editing->copy(Side::LEFT, [0]))->toBeFalse()
        ->and($editing->copy(Side::LEFT, []))->toBeFalse()
        ->and($editing->copySection(Side::LEFT, 0))->toBeFalse()
        ->and($editing->canUndo())->toBeFalse()
        ->and($editing->isModified(Side::RIGHT))->toBeFalse();
});

it('copies a selected row that is no important difference', function () {
    $editing = EditedPairs::aligned(['  a|a']);
    $editing->copy(Side::LEFT, [0]);

    expect(EditedPairs::rows($editing))->toBe(['  a|  a'])
        ->and($editing->comparison->row(0)->result)->toBe(LineResult::SAME);
});

// Line endings

it('keeps the endings of the target unless endings are compared', function (bool $compared, string $after) {
    $editing = EditedPairs::of("a();\r\nb();\r\nc();", "a();\nc();", new Settings(compareLineEndings: $compared));
    $editing->copy(Side::LEFT, [0, 1]);

    expect($editing->comparison->right->toBytes())->toBe($after);
})->with([
    'not compared' => [false, "a();\nb();\nc();"],
    'compared' => [true, "a();\r\nb();\r\nc();"],
]);

it('gives a line copied from the end of a file an ending when more follows it', function (bool $compared) {
    $editing = EditedPairs::aligned(['a|a', 'b|x', '~|y'], new Settings(compareLineEndings: $compared), ending: "\r\n");
    $editing->copy(Side::LEFT, [1]);

    expect($editing->comparison->right->toBytes())->toBe("a\r\nb\r\ny");
})->with([false, true]);

it('gives the last line of the target no ending, whatever the source has', function (bool $compared) {
    $editing = EditedPairs::aligned(['a|x', 'b|~'], new Settings(compareLineEndings: $compared));
    $editing->copy(Side::LEFT, [0]);

    expect($editing->comparison->right->toBytes())->toBe('a');
})->with([false, true]);

it('gives the old last line an ending when a line is copied below it', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|~', '|~'], ending: "\r\n");
    $editing->copy(Side::LEFT, [1, 2]);

    expect($editing->comparison->right->toBytes())->toBe("a\nb\n");
});

it('copies the ending onto an old last line when a line is copied below it', function () {
    $editing = EditedPairs::of("a();\r\nb();", 'a();', new Settings(compareLineEndings: true));
    $editing->copy(Side::LEFT, [0, 1]);

    expect($editing->comparison->right->toBytes())->toBe("a();\r\nb();")
        ->and($editing->comparison->result())->toBe(ComparisonResult::SAME);
});

it('takes the final newline away with the empty last line', function () {
    $editing = EditedPairs::aligned(['a|a', '~|']);

    expect($editing->comparison->right->toBytes())->toBe("a\n");

    $editing->copy(Side::LEFT, [1]);

    expect($editing->comparison->right->toBytes())->toBe('a')
        ->and(EditedPairs::rows($editing))->toBe(['a|a']);
});

it('makes the two sides the same when everything is copied', function () {
    $editing = EditedPairs::of("a();\nb();\n\nc();\n", "x();\nb();\nc();\ny();\nz();");
    $editing->copy(Side::LEFT, array_keys($editing->comparison->rows()));

    expect($editing->comparison->right->toBytes())->toBe($editing->comparison->left->toBytes())
        ->and($editing->comparison->sections())->toBe(0);
});

// What is refused

it('is refused when the target can only be read, and not when the source is', function () {
    $editing = EditedPairs::of('a', 'b');
    $editing->allowEditing(Side::RIGHT, false);

    expect(fn () => $editing->copy(Side::LEFT, [0]))->toThrow(ReadOnlyDocument::class)
        ->and($editing->copy(Side::RIGHT, [0]))->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe(['b|b']);
});

it('copies five hundred rows into a file of twenty thousand', function () {
    $lines = array_map(fn (int $number) => "\$value{$number} = compute({$number});", range(1, 20_000));
    $right = $lines;
    array_splice($right, 10_000, 500);
    $editing = EditedPairs::of(implode("\n", $lines), implode("\n", $right));

    expect($editing->comparison->sectionAt(10_100)->count)->toBe(500);

    $editing->copySection(Side::LEFT, 10_100);

    expect($editing->comparison->result())->toBe(ComparisonResult::SAME)
        ->and(EditedPairs::fault($editing))->toBeNull();
});
