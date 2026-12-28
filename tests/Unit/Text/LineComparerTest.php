<?php

use App\Text\Importance;
use App\Text\Line;
use App\Text\LineComparer;
use App\Text\LineEnding;
use App\Text\LineResult;
use App\Text\RowState;
use App\Text\Settings;

function compareTexts(string $left, string $right, Settings $settings = new Settings): LineResult
{
    return new LineComparer($settings)->compare(new Line($left), new Line($right));
}

it('compares two lines by their important characters', function (string $left, string $right, LineResult $result) {
    expect(compareTexts($left, $right))->toBe($result)
        ->and(compareTexts($right, $left))->toBe($result);
})->with([
    'identical' => ['$a = 1;', '$a = 1;', LineResult::SAME],
    'both empty' => ['', '', LineResult::SAME],
    'indentation' => ["\t\$a = 1;", '    $a = 1;', LineResult::UNIMPORTANT],
    'trailing whitespace' => ['$a = 1;', '$a = 1;  ', LineResult::UNIMPORTANT],
    'the amount of embedded whitespace' => ['$a  =  1;', '$a = 1;', LineResult::UNIMPORTANT],
    'embedded whitespace against none' => ['int x', 'intx', LineResult::UNIMPORTANT],
    'blank against empty' => ["  \t", '', LineResult::UNIMPORTANT],
    'a tab against a space' => ["a\tb", 'a b', LineResult::UNIMPORTANT],
    'a changed character' => ['$a = 1;', '$a = 2;', LineResult::IMPORTANT],
    'an added character' => ['$a = 1;', '$a = 10;', LineResult::IMPORTANT],
    'the same characters in another order' => ['ab', 'ba', LineResult::IMPORTANT],
    'text against empty' => ['a', '', LineResult::IMPORTANT],
    'letter case' => ['$Foo', '$foo', LineResult::IMPORTANT],
    'outside the Basic Multilingual Plane' => ['x 😀', 'x 😁', LineResult::IMPORTANT],
    'one character against its combining form' => ["\u{E9}", "e\u{301}", LineResult::IMPORTANT],
    'a no-break space, which is not whitespace here' => ["a\u{A0}b", 'a b', LineResult::IMPORTANT],
]);

it('takes letter case as unimportant when the switch is off', function () {
    $settings = new Settings(new Importance(caseSensitive: false));

    expect(compareTexts('$Foo', '$fOO', $settings))->toBe(LineResult::UNIMPORTANT)
        ->and(compareTexts('$Foo', '$foo', $settings))->toBe(LineResult::UNIMPORTANT)
        ->and(compareTexts('$Foo', '$Foo', $settings))->toBe(LineResult::SAME)
        ->and(compareTexts('$Foo', '$Bar', $settings))->toBe(LineResult::IMPORTANT);
});

it('takes whitespace as important where it is set so', function () {
    expect(compareTexts(' a', 'a', new Settings(new Importance(leadingWhitespace: true))))->toBe(LineResult::IMPORTANT)
        ->and(compareTexts('a ', 'a', new Settings(new Importance(leadingWhitespace: true))))->toBe(LineResult::UNIMPORTANT);
});

it('sees a difference at the very end of a very long line', function () {
    $long = str_repeat('x', 1_000_000);

    expect(compareTexts($long.'1', $long.'2'))->toBe(LineResult::IMPORTANT)
        ->and(compareTexts($long.'1', ' '.$long.'1'))->toBe(LineResult::UNIMPORTANT);
});

it('looks at line endings only when it is asked to, and then first', function () {
    $off = new LineComparer;
    $on = new LineComparer(new Settings(compareLineEndings: true));

    expect($off->compare(new Line('a', LineEnding::WINDOWS), new Line('a', LineEnding::UNIX)))->toBe(LineResult::SAME)
        ->and($on->compare(new Line('a', LineEnding::WINDOWS), new Line('a', LineEnding::UNIX)))->toBe(LineResult::IMPORTANT)
        ->and($on->compare(new Line('a', LineEnding::WINDOWS), new Line(' a', LineEnding::UNIX)))->toBe(LineResult::IMPORTANT)
        ->and($on->compare(new Line('a', LineEnding::UNIX), new Line('a')))->toBe(LineResult::IMPORTANT)
        ->and($on->compare(new Line('a', LineEnding::WINDOWS), new Line('a', LineEnding::DAMAGED_WINDOWS)))->toBe(LineResult::IMPORTANT)
        ->and($on->compare(new Line('a', LineEnding::UNIX), new Line(' a', LineEnding::UNIX)))->toBe(LineResult::UNIMPORTANT);
});

it('judges a line that is on one side only', function (Line $line, bool $always, LineResult $result) {
    $comparer = new LineComparer(new Settings(orphansAlwaysImportant: $always));

    expect($comparer->compare($line, null))->toBe($result)
        ->and($comparer->compare(null, $line))->toBe($result);
})->with([
    'the empty last line of a file' => [new Line(''), false, LineResult::SAME],
    'a line with important characters' => [new Line('a', LineEnding::UNIX), false, LineResult::IMPORTANT],
    'an empty line' => [new Line('', LineEnding::UNIX), false, LineResult::UNIMPORTANT],
    'a blank line' => [new Line("\t ", LineEnding::UNIX), false, LineResult::UNIMPORTANT],
    'a blank last line' => [new Line(' '), false, LineResult::UNIMPORTANT],
    'orphans always important: an empty line' => [new Line('', LineEnding::UNIX), true, LineResult::IMPORTANT],
    'orphans always important: the empty last line, as that rule is first' => [new Line(''), true, LineResult::IMPORTANT],
]);

it('refuses to compare nothing with nothing', function () {
    new LineComparer()->compare(null, null);
})->throws(InvalidArgumentException::class);

it('reads unimportant results as the same when they are ignored', function (LineResult $result, LineResult $ignored) {
    expect($result->under(new Settings(ignoreUnimportant: true)))->toBe($ignored)
        ->and($result->under(new Settings))->toBe($result);
})->with([
    [LineResult::UNKNOWN, LineResult::UNKNOWN],
    [LineResult::SAME, LineResult::SAME],
    [LineResult::UNIMPORTANT, LineResult::SAME],
    [LineResult::REPLACED, LineResult::SAME],
    [LineResult::IMPORTANT, LineResult::IMPORTANT],
]);

it('follows the table of row states', function (LineResult $result, ?RowState $left, ?RowState $right, ?RowState $both) {
    expect(RowState::of($result, left: true, right: false))->toBe($left)
        ->and(RowState::of($result, left: false, right: true))->toBe($right)
        ->and(RowState::of($result, left: true, right: true))->toBe($both);
})->with([
    [LineResult::SAME, RowState::UNCHANGED, RowState::UNCHANGED, RowState::UNCHANGED],
    [LineResult::UNIMPORTANT, RowState::LEFT_ORPHAN_UNIMPORTANT, RowState::RIGHT_ORPHAN_UNIMPORTANT, RowState::CHANGED_UNIMPORTANT],
    [LineResult::REPLACED, RowState::LEFT_ORPHAN_UNIMPORTANT, RowState::RIGHT_ORPHAN_UNIMPORTANT, RowState::CHANGED_UNIMPORTANT],
    [LineResult::IMPORTANT, RowState::LEFT_ORPHAN_IMPORTANT, RowState::RIGHT_ORPHAN_IMPORTANT, RowState::CHANGED_IMPORTANT],
    'not compared yet' => [LineResult::UNKNOWN, null, null, null],
]);

it('has no state for a row without lines', function () {
    RowState::of(LineResult::SAME, left: false, right: false);
})->throws(InvalidArgumentException::class);
