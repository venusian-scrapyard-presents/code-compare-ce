<?php

use App\Drawing\Bracket;
use App\Drawing\Palette;
use App\Drawing\TextLayout;
use App\Drawing\TextPainter;
use App\Drawing\TextScene;
use App\Text\Side;
use App\Text\Viewing\Differences;
use App\Text\Viewing\Ruler;
use App\Text\Viewing\Selection;
use App\Text\Viewing\VisibleRows;
use Surface\Drawing\CommandDump;
use Tests\Fixtures\DrawnTexts;
use Tests\Fixtures\EditedPairs;
use Tests\Fixtures\FixedLine;

// Panes of 500 points, 10 rows of 16 points high, characters 10 points wide.
beforeEach(function () {
    $this->selection = new Selection;
    $this->selection->place(Side::LEFT, 0);
    $this->painter = new TextPainter(new Palette(require dirname(__DIR__, 3).'/config/colors.php'), FixedLine::lettering(), FixedLine::lettering(4.0));
    $this->open = function (array $rows, bool $ignoring = false): void {
        $this->comparison = EditedPairs::aligned($rows)->comparison;
        $this->differences = new Differences($this->comparison, $ignoring);
        $this->rows = VisibleRows::all(count($this->comparison));
    };
    $this->scene = fn (float $top = 0.0, float $left = 0.0, mixed ...$with) => TextScene::of(
        new TextLayout(1003.0, 160.0, top: $top, left: $left, digits: [2, 2], rowHeight: 16.0, digitWidth: 4.0),
        $this->comparison, $this->rows, $this->differences, $this->selection, $this->painter->ruler, ...$with,
    );
    $this->dump = function (object $drawing): string {
        $drawing->commands->play($dump = new CommandDump);

        return (string) $dump;
    };
});

it('has only the rows that show, with the numbers their files give them', function () {
    ($this->open)([...array_fill(0, 20, 'a|a'), '~|new', ...array_fill(0, 20, 'b|b')]);
    $rows = ($this->scene)(18.5)->rows;

    expect(array_keys($rows))->toBe(array_map(fn (int $row) => "row {$row}", range(18, 28)))
        ->and($rows['row 20']->left->text)->toBeNull()
        ->and($rows['row 20']->left->number)->toBeNull()
        ->and($rows['row 20']->right->number)->toBe(21)
        ->and($rows['row 21']->left->number)->toBe(21)
        ->and($rows['row 21']->right->number)->toBe(22);
});

it('colours a row by its state, on the sides that have a line', function () {
    ($this->open)(['a|a', 'b1|b2', 'c  c|c c', 'only|~', ' |~']);
    $colors = array_map(fn ($look) => [$look->left->background, $look->right->background], array_values(($this->scene)()->rows));

    expect($colors)->toBe([
        ['window', 'window'],
        ['row-important', 'row-important'],
        ['row-unimportant', 'row-unimportant'],
        ['row-important-orphan', 'window'],
        ['row-unimportant-orphan', 'window'],
    ]);

    ($this->open)(['c  c|c c'], ignoring: true);
    $look = ($this->scene)()->rows['row 0'];
    expect([$look->left->background, $look->left->marks, $look->left->bracket])->toBe(['window', [], null]);
});

it('marks what differs inside a line', function () {
    ($this->open)(['total = 1;|total  = 2;', 'a b|~']);
    $rows = ($this->scene)()->rows;

    expect($rows['row 0']->left->marks)->toBe([[8, 9, 'text-important']])
        ->and($rows['row 0']->right->marks)->toBe([[6, 7, 'text-unimportant'], [9, 10, 'text-important']])
        ->and($rows['row 1']->left->marks)->toBe([[0, 1, 'text-important'], [1, 2, 'text-unimportant'], [2, 3, 'text-important']]);
});

it('has a bracket beside each section, in both gutters', function () {
    ($this->open)(['a|a', 'b|c', 'x|~', 'y|z', 'a|a', '~|q', 'a|a']);
    $brackets = array_map(fn ($look) => $look->left->bracket, array_values(($this->scene)()->rows));

    expect($brackets)->toBe([null, Bracket::START, Bracket::MIDDLE, Bracket::END, null, Bracket::SINGLE, null]);

    // Sections that a filter brings under each other stay apart.
    $this->rows = VisibleRows::of($this->comparison, differences: true, same: false);
    expect(($this->scene)()->rows['row 3']->right->bracket)->toBe(Bracket::END)
        ->and(($this->scene)()->rows['row 5']->right->bracket)->toBe(Bracket::SINGLE);
});

it('shows the caret and the selection on their side, and the current row on both', function () {
    ($this->open)(["\tab|\tab", 'cd|cd', 'ef|ef']);
    $this->selection->select(Side::RIGHT, 0, 1, 2, 1);
    $rows = ($this->scene)(hasFocus: true, hasCaret: true)->rows;

    expect($rows['row 0']->right->selected)->toBe([80.0, null])
        ->and($rows['row 1']->right->selected)->toBe([0.0, null])
        ->and($rows['row 2']->right->selected)->toBe([0.0, 10.0])
        ->and($rows['row 2']->right->caret)->toBe(10.0)
        ->and($rows['row 2']->left->selected)->toBeNull()
        ->and($rows['row 2']->isCurrent)->toBeTrue()
        ->and($rows['row 1']->isCurrent)->toBeFalse()
        ->and(($this->scene)()->rows['row 2']->right->caret)->toBeNull();
});

it('is the same scene while nothing changes, and another once anything looks otherwise', function () {
    ($this->open)(['a|a', 'b|b', 'c|c']);
    $before = ($this->scene)();
    expect(($this->scene)() == $before)->toBeTrue()
        ->and(($this->scene)(left: 5.0) == $before)->toBeFalse()
        ->and(($this->scene)(hasFocus: true) == $before)->toBeFalse()
        ->and(($this->scene)(dropSide: Side::LEFT) == $before)->toBeFalse();

    $this->selection->place(Side::LEFT, 2);
    $moved = ($this->scene)();

    expect($moved == $before)->toBeFalse()
        ->and(array_keys(array_filter($moved->rows, fn ($look, string $key) => $look != $before->rows[$key], ARRAY_FILTER_USE_BOTH)))->toBe(['row 0', 'row 2']);
});

it('puts off working out more marks when there is no time, and is then behind', function () {
    ($this->open)(['a1|a2', 'b1|b2', 'c1|c2']);
    $left = 2;
    $scene = ($this->scene)(goesOn: function () use (&$left) {
        return $left-- > 0;
    });

    expect($scene->isBehind)->toBeTrue()
        ->and($scene->rows['row 1']->left->marks)->not->toBe([])
        ->and($scene->rows['row 2']->left->marks)->toBe([])
        ->and($scene->rows['row 2']->left->background)->toBe('row-important');

    // What is known needs no time.
    expect(($this->scene)(goesOn: fn () => false)->rows['row 1']->left->marks)->not->toBe([])
        ->and(($this->scene)()->isBehind)->toBeFalse()
        ->and(($this->scene)()->rows['row 2'] == $scene->rows['row 2'])->toBeFalse()
        ->and(($this->scene)()->rows['row 1'] == $scene->rows['row 1'])->toBeTrue();
});

it('draws a scene once, and then all of it when anything in it changed', function () {
    ($this->open)(['a|a', 'b|b', 'c|c']);
    $count = fn ($drawing) => $drawing->commands->count();
    $whole = $count($this->painter->draw(($this->scene)()));
    expect($this->painter->draw(($this->scene)()))->toBeNull();

    $this->selection->place(Side::LEFT, 1);

    expect($count($this->painter->draw(($this->scene)())))->toBe($whole)
        ->and($this->painter->draw(($this->scene)()))->toBeNull()
        ->and($count($this->painter->draw(($this->scene)(), whole: true)))->toBe($whole);
});

it('draws a line in the colours of its parts, without its spaces', function () {
    ($this->open)(['  one two|  one 2']);
    $drawn = DrawnTexts::in($this->painter->draw(($this->scene)()));

    // The left text begins 33 points across: 14 of buttons, 11 of numbers, 4 and 4.
    expect($drawn)->toContain(['one', 53.0, '#000000'], ['two', 93.0, '#FF0000'], ['2', 596.0, '#FF0000']);
});

it('draws only the characters of a long line that show', function () {
    ($this->open)([str_repeat('x', 1000).'|'.str_repeat('y', 10)]);
    $drawn = DrawnTexts::in($this->painter->draw(($this->scene)(left: 105.0)));
    $line = array_find($drawn, fn (array $text) => str_starts_with($text[0], 'x'));

    // The first of them is half cut off, and 467 points hold 47 more.
    expect(strlen($line[0]))->toBe(48)
        ->and($line[1])->toBe(28.0);
});

it('shows spaces, tabs and line endings when it is asked to', function () {
    ($this->open)(["\ta b|\ta  b", 'c|c']);
    $drawn = DrawnTexts::in($this->painter->draw(($this->scene)(hasWhitespace: true)));

    expect($drawn)->toContain(['»', 33.0, '#C3C3C3'], ['·', 123.0, '#C3C3C3'], ['¶', 143.0, '#C3C3C3'])
        ->and(array_filter($drawn, fn (array $text) => $text[0] === '·' && $text[2] === '#0000FF'))->toHaveCount(1);

    // The last line has no ending.
    expect(array_filter($drawn, fn (array $text) => $text[0] === '¶'))->toHaveCount(2);
});

it('shows a control character as a box with its number', function () {
    ($this->open)(["a\x07b|a\x07b"]);

    expect(DrawnTexts::in($this->painter->draw(($this->scene)())))->toContain(['07', 49.0, '#000000'], ['b', 63.0, '#000000']);
});

it('draws lines over a gap that go on where those of the row above end', function () {
    ($this->open)(['a|a', '~|b', '~|c']);
    $dump = ($this->dump)($this->painter->draw(($this->scene)()));

    // Rows of 16 points are two turns of a pattern of 8, so both rows have the same path.
    expect(preg_match_all('/^\s*stroke (path:\d+)/m', $dump, $paths))->toBe(2)
        ->and($paths[1][0])->toBe($paths[1][1]);
});

it('has a bar for hidden rows that says how many, or a mere line', function () {
    ($this->open)([...array_fill(0, 1200, 'a|a'), 'b|c', 'd|d']);
    $this->rows = VisibleRows::of($this->comparison, differences: true, same: false, barHeight: 0.5);
    $scene = ($this->scene)();

    expect(array_keys($scene->rows))->toBe(['bar 0', 'row 1200', 'bar 1201'])
        ->and($scene->rows['bar 0']->hidden)->toBe(1200)
        ->and($scene->rect($scene->rows['bar 0'])->height)->toBe(8.0)
        ->and(($this->scene)(hasCounts: false)->rect($scene->rows['bar 0'])->height)->toBe(1.0)
        ->and(array_column(DrawnTexts::in($this->painter->draw($scene)), 0))->toContain('1,200 lines', '1 line');
});

it('says something in place of the rows of each pane', function () {
    $scene = new TextScene(new TextLayout(1003.0, 160.0), messages: ['Drop a file here', null]);

    expect(array_column(DrawnTexts::in($this->painter->draw($scene)), 0))->toBe(['Drop a file here']);
});

it('draws the selection from its first character to its last, paler without the keyboard', function () {
    ($this->open)(['abcd|abcd', 'ef|ef']);
    $this->selection->select(Side::LEFT, 0, 1, 0, 3);
    $palette = new Palette(require dirname(__DIR__, 3).'/config/colors.php');
    $in = function (string $color, bool $hasFocus) use ($palette): array {
        $dump = ($this->dump)($this->painter->draw(($this->scene)(hasFocus: $hasFocus), whole: true));

        return array_values(array_map(trim(...), preg_grep(sprintf('/fill-rect .*%08X/i', $palette->color($color)), explode("\n", $dump))));
    };

    // The left text begins at 33, and two characters of 10 points are selected after the first.
    expect($in('selection', true))->toHaveCount(1)
        ->and($in('selection', true)[0])->toContain('fill-rect 43 0 20 16')
        ->and($in('selected-text-unfocused', false)[0])->toContain('fill-rect 43 0 20 16')
        ->and($in('selection', false))->toBe([]);
});

it('draws the caret before its character', function () {
    ($this->open)(['abcd|abcd']);
    $this->selection->place(Side::LEFT, 0, 2);

    expect(($this->dump)($this->painter->draw(($this->scene)(hasFocus: true, hasCaret: true))))->toContain('fill-rect 53 0 2 16')
        ->and(($this->dump)($this->painter->draw(($this->scene)(hasFocus: true, hasCaret: false))))->not->toContain('fill-rect 53 0 2 16');
});

it('tints the pane that a dragged file is over', function () {
    ($this->open)(['a|a']);
    $color = sprintf('%08X', new Palette(require dirname(__DIR__, 3).'/config/colors.php')->color('drop'));
    $lines = preg_grep("/{$color}/i", explode("\n", ($this->dump)($this->painter->draw(($this->scene)(dropSide: Side::RIGHT)))));

    expect($lines)->toHaveCount(1)->and(array_last($lines))->toContain('503 0 500 160');
});

it('draws a mere line for hidden rows when their number is not to be shown', function () {
    ($this->open)([...array_fill(0, 12, 'a|a'), 'b|c']);
    $this->rows = VisibleRows::of($this->comparison, differences: true, same: false, barHeight: 0.5);

    expect(array_column(DrawnTexts::in($this->painter->draw(($this->scene)(hasCounts: true))), 0))->toContain('12 lines')
        ->and(array_column(DrawnTexts::in($this->painter->draw(($this->scene)(hasCounts: false))), 0))->not->toContain('12 lines');
});
