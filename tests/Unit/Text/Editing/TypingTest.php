<?php

use App\Text\ComparisonResult;
use App\Text\Document;
use App\Text\Editing\EditingAids;
use App\Text\Editing\Position;
use App\Text\LineResult;
use App\Text\ReadOnlyDocument;
use App\Text\Side;
use Tests\Fixtures\EditedPairs;

// The table "Typing and the alignment"

it('keeps the row when characters are typed within a line, and compares it again at once', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|bx', 'c|c']);
    $caret = $editing->insert(Side::LEFT, Position::inLine(1, 1), 'x');

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'bx|bx', 'c|c'])
        ->and($caret)->toEqual(Position::inLine(1, 2))
        ->and($editing->comparison->row(1)->result)->toBe(LineResult::SAME)
        ->and($editing->comparison->sections())->toBe(0)
        ->and($editing->comparison->result())->toBe(ComparisonResult::SAME);

    $editing->insert(Side::RIGHT, Position::inLine(0, 0), 'z');

    expect($editing->comparison->row(0)->result)->toBe(LineResult::IMPORTANT)
        ->and($editing->comparison->sections())->toBe(1)
        ->and($editing->comparison->result())->toBe(ComparisonResult::IMPORTANT_DIFFERENCES);
});

it('sees a change between texts that are the same number', function () {
    $editing = EditedPairs::aligned(['1|1']);
    $editing->insert(Side::LEFT, Position::inLine(0, 1), '.0');
    $editing->deleteBefore(Side::RIGHT, Position::inLine(0, 1));
    $editing->insert(Side::RIGHT, Position::inLine(0), '1e0');

    expect(EditedPairs::rows($editing))->toBe(['1.0|1e0']);

    $editing->copy(Side::LEFT, [0]);

    expect(EditedPairs::rows($editing))->toBe(['1.0|1.0']);
});

it('fills a gap directly below with a new line, which then meets the line opposite', function () {
    $editing = EditedPairs::aligned(['a|a', '~|b', 'c|c']);
    $caret = $editing->insert(Side::LEFT, Position::inLine(0, 1), "\nb");

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'b|b', 'c|c'])
        ->and($caret)->toEqual(Position::inLine(1, 1))
        ->and($editing->comparison->result())->toBe(ComparisonResult::SAME);
});

it('makes a new row, with a gap opposite, for a new line with no gap below', function () {
    $editing = EditedPairs::aligned(['a|a', 'c|c']);
    $editing->insert(Side::RIGHT, Position::inLine(0, 1), "\nb");

    expect(EditedPairs::rows($editing))->toBe(['a|a', '~|b', 'c|c'])
        ->and(EditedPairs::fault($editing))->toBeNull();
});

it('fills the gaps below with several new lines and makes rows for the rest', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x', '~|y', 'c|c']);
    $caret = $editing->insert(Side::LEFT, Position::inLine(0, 1), "\n1\n2\n3\n4");

    expect(EditedPairs::rows($editing))->toBe(['a|a', '1|x', '2|y', '3|~', '4|~', 'c|c'])
        ->and($caret)->toEqual(Position::inLine(4, 1));
});

it('does not take a gap that is not directly below', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b', '~|x']);
    $editing->insert(Side::LEFT, Position::inLine(0, 1), "\nn");

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'n|~', 'b|b', '~|x']);
});

it('puts text typed on a gap in as a new line after the nearest line above', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x', '~|y', '~|z', 'c|c']);
    $caret = $editing->insert(Side::LEFT, Position::onGap(3), 'n');

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'n|x', '~|y', '~|z', 'c|c'])
        ->and($caret)->toEqual(Position::inLine(1, 1));
});

it('starts the file with text typed on a gap that has no line above', function () {
    $editing = EditedPairs::aligned(['~|x', '~|y', 'c|c']);
    $editing->insert(Side::LEFT, Position::onGap(1), 'n');

    expect(EditedPairs::rows($editing))->toBe(['n|x', '~|y', 'c|c'])
        ->and($editing->comparison->left->toBytes())->toBe("n\nc");
});

it('adds the missing blank lines first when text is typed past the end of the file', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x', '~|y', '~|z']);
    $caret = $editing->insert(Side::LEFT, Position::onGap(3), 'z');

    expect(EditedPairs::rows($editing))->toBe(['a|a', '|x', '|y', 'z|z'])
        ->and($editing->comparison->left->toBytes())->toBe("a\n\n\nz")
        ->and($caret)->toEqual(Position::inLine(3, 1));
});

it('makes the rows it needs when text is typed below the last row', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x']);
    $editing->insert(Side::LEFT, Position::onGap(3), 'n');

    expect(EditedPairs::rows($editing))->toBe(['a|a', '|x', '|~', 'n|~'])
        ->and(EditedPairs::fault($editing))->toBeNull();
});

it('puts several lines typed on a gap in as lines of their own', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x', '~|y', 'c|c']);
    $caret = $editing->insert(Side::LEFT, Position::onGap(1), "x\ny\n");

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'x|x', 'y|y', 'c|c'])
        ->and($caret)->toEqual(Position::inLine(3));
});

it('keeps the final newline of text typed on a gap at the end of the file', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x', '~|']);
    $editing->insert(Side::LEFT, Position::onGap(1), "x\n");

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'x|x', '|'])
        ->and($editing->comparison->left->toBytes())->toBe("a\nx\n");
});

// Which row a line keeps

it('leaves a line on its row when whole lines go in before its text', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|b']);
    $caret = $editing->insert(Side::LEFT, Position::inLine(1, 0), "x\ny\n");

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'x|~', 'y|~', 'b|b'])
        ->and($caret)->toEqual(Position::inLine(3));
});

it('fills the gaps above a line from the top with what goes in before its text', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x', '~|y', 'b|b']);
    $editing->insert(Side::LEFT, Position::inLine(1, 0), "x\n");

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'x|x', '~|y', 'b|b']);
});

it('splits a line in its middle: the first part stays on the row', function () {
    $editing = EditedPairs::aligned(['ab|ab', 'c|c']);
    $caret = $editing->breakLine(Side::LEFT, Position::inLine(0, 1));

    expect(EditedPairs::rows($editing))->toBe(['a|ab', 'b|~', 'c|c'])
        ->and($caret)->toEqual(Position::inLine(1));
});

it('puts a block typed on an empty line there and below it', function () {
    $editing = EditedPairs::aligned(['|x', '~|y', 'c|c']);
    $editing->insert(Side::LEFT, Position::inLine(0), "x\ny");

    expect(EditedPairs::rows($editing))->toBe(['x|x', 'y|y', 'c|c']);
});

// Endings

it('ends a new line in the style of the file, or with LF in a file with no ending', function (string $bytes, string $after) {
    $editing = EditedPairs::of($bytes, 'other');
    $editing->breakLine(Side::LEFT, Position::inLine(0, 1));

    expect($editing->comparison->left->toBytes())->toBe($after);
})->with([
    'Windows' => ["ab\r\nc", "a\r\nb\r\nc"],
    'Macintosh' => ["ab\rc", "a\rb\rc"],
    'mixed, by the first ending' => ["ab\r\nc\nd", "a\r\nb\r\nc\nd"],
    'none' => ['ab', "a\nb"],
]);

it('keeps the endings found inside inserted text', function () {
    $editing = EditedPairs::of("a\nb", 'x');
    $editing->insert(Side::LEFT, Position::inLine(0, 1), "1\r\n2\r\n3");

    expect($editing->comparison->left->toBytes())->toBe("a1\r\n2\r\n3\nb");
});

// Replacing a selection

it('types over a selection, given from either end', function (bool $backwards) {
    $editing = EditedPairs::aligned(['one two|one two', 'b|b']);
    $ends = [Position::inLine(0, 4), Position::inLine(0, 7)];
    $caret = $editing->insert(Side::LEFT, $ends[$backwards ? 1 : 0], '2', $ends[$backwards ? 0 : 1]);

    expect(EditedPairs::rows($editing))->toBe(['one 2|one two', 'b|b'])
        ->and($caret)->toEqual(Position::inLine(0, 5));

    $editing->undo();

    expect(EditedPairs::rows($editing))->toBe(['one two|one two', 'b|b'])
        ->and($editing->canUndo())->toBeFalse();
})->with([false, true]);

it('puts lines over selected whole lines back on their rows', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|x', 'c|y', 'd|d']);
    $editing->insert(Side::LEFT, Position::inLine(1), "x\ny\n", Position::inLine(3));

    expect(EditedPairs::rows($editing))->toBe(['a|a', 'x|x', 'y|y', 'd|d']);
});

it('breaks the line when Enter replaces a selection that starts on a gap', function () {
    $editing = EditedPairs::aligned(['a|a', '~|x', 'bc|bc']);
    $caret = $editing->breakLine(Side::LEFT, Position::onGap(1), Position::inLine(1, 1));

    expect($editing->comparison->left->toBytes())->toBe("a\n\nc")
        ->and($caret)->toEqual(Position::inLine(2));
});

// Editing aids

it('starts a new line with the whitespace the line above starts with', function () {
    $editing = EditedPairs::aligned(["\t  if|x", 'end|end']);
    $caret = $editing->breakLine(Side::LEFT, Position::inLine(0, 5));

    expect($editing->comparison->left->toBytes())->toBe("\t  if\n\t  \nend")
        ->and($caret)->toEqual(Position::inLine(1, 3));
});

it('takes no more whitespace than stands before the caret, and leaves the line on its row', function () {
    $editing = EditedPairs::aligned(['    x|    x', 'y|y']);
    $caret = $editing->breakLine(Side::LEFT, Position::inLine(0, 2));

    expect(EditedPairs::rows($editing))->toBe(['  |~', '    x|    x', 'y|y'])
        ->and($caret)->toEqual(Position::inLine(1, 2));
});

it('does not indent a new line when the aid is off', function () {
    $editing = EditedPairs::aligned(['  a|a'], aids: new EditingAids(autoIndent: false));
    $editing->breakLine(Side::LEFT, Position::inLine(0, 3));

    expect($editing->comparison->left->toBytes())->toBe("  a\n");
});

it('makes one new line, indented, for Enter on a gap', function () {
    $editing = EditedPairs::aligned(['  a|a', '~|x', '~|y', 'c|c']);
    $caret = $editing->breakLine(Side::LEFT, Position::onGap(2));

    expect(EditedPairs::rows($editing))->toBe(['  a|a', '  |x', '~|y', 'c|c'])
        ->and($caret)->toEqual(Position::inLine(1, 2));
});

it('puts in a tab, or spaces to the next stop', function () {
    $tabs = EditedPairs::aligned(['ab|x']);
    $spaces = EditedPairs::aligned(['ab|x'], aids: new EditingAids(tabInsertsSpaces: true, tabStop: 4));

    expect($tabs->tab(Side::LEFT, Position::inLine(0, 1)))->toEqual(Position::inLine(0, 2))
        ->and($spaces->tab(Side::LEFT, Position::inLine(0, 1)))->toEqual(Position::inLine(0, 4))
        ->and(EditedPairs::rows($tabs))->toBe(["a\tb|x"])
        ->and(EditedPairs::rows($spaces))->toBe(['a   b|x']);
});

// What is refused

it('refuses a place that is not there and changes nothing', function (Position $at) {
    $editing = EditedPairs::aligned(['é|a', '~|b']);

    expect(fn () => $editing->insert(Side::LEFT, $at, 'x'))->toThrow(Exception::class)
        ->and(EditedPairs::rows($editing))->toBe(['é|a', '~|b'])
        ->and($editing->canUndo())->toBeFalse();
})->with([
    'a line past the last' => [Position::inLine(1)],
    'an offset past the end' => [Position::inLine(0, 3)],
    'an offset inside a character' => [Position::inLine(0, 1)],
    'a gap where there is a line' => [Position::onGap(0)],
]);

it('refuses text that is not UTF-8 before it takes a selection out', function () {
    $editing = EditedPairs::aligned(['abc|abc']);

    expect(fn () => $editing->insert(Side::LEFT, Position::inLine(0), "\xFF", Position::inLine(0, 2)))->toThrow(InvalidArgumentException::class)
        ->and(EditedPairs::rows($editing))->toBe(['abc|abc']);
});

it('refuses every edit of a side that can only be read, and says why', function () {
    $editing = EditedPairs::of('a', "\xE9\nb");

    expect($editing->isReadOnly(Side::RIGHT))->toBeTrue()
        ->and($editing->isReadOnly(Side::LEFT))->toBeFalse()
        ->and(fn () => $editing->insert(Side::RIGHT, Position::inLine(0), 'x'))->toThrow(ReadOnlyDocument::class, 'line 1');

    $editing->allowEditing(Side::LEFT, false);

    expect($editing->isReadOnly(Side::LEFT))->toBeTrue()
        ->and($editing->whyReadOnly(Side::LEFT))->toContain('turned off')
        ->and(fn () => $editing->breakLine(Side::LEFT, Position::inLine(0)))->toThrow(ReadOnlyDocument::class);

    $editing->allowEditing(Side::LEFT);

    expect($editing->isReadOnly(Side::LEFT))->toBeFalse();
});

it('edits one line of twenty thousand and leaves every other as it is', function () {
    $lines = array_map(fn (int $number) => "\$value{$number} = compute({$number});", range(1, 20_000));
    $editing = EditedPairs::of(implode("\n", $lines), implode("\n", $lines));
    $editing->insert(Side::RIGHT, Position::inLine(12_345), '// ');
    $editing->breakLine(Side::RIGHT, Position::inLine(5_000));

    expect($editing->comparison->right)->toHaveCount(20_001)
        ->and($editing->comparison->sections())->toBe(2)
        ->and(array_diff_assoc($lines, array_map(fn ($line) => $line->text, Document::fromBytes($editing->comparison->left->toBytes())->lines())))->toBe([])
        ->and(EditedPairs::fault($editing))->toBeNull();
});
