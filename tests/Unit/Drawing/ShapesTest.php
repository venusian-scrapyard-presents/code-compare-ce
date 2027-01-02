<?php

use App\Drawing\Expander;
use App\Drawing\GutterMark;
use App\Drawing\Mark;
use App\Drawing\Palette;
use App\Drawing\Shapes;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\CommandDump;

beforeEach(function () {
    $this->palette = new Palette(require dirname(__DIR__, 3).'/config/colors.php');
    $this->shapes = new Shapes($this->palette);

    // What is drawn, one command on a line, with no space before it.
    $this->drawn = function (Closure $draw): array {
        $draw($buffer = new CommandBuffer);
        $buffer->finish()->play($dump = new CommandDump);

        return array_map(trim(...), explode("\n", trim((string) $dump)));
    };
    $this->color = fn (string $name): string => sprintf('%08X', $this->palette->color($name));

    // How many of the commands that begin with a word are in a colour.
    $this->count = fn (array $drawn, string $command, string $color): int => count(array_filter(
        $drawn, fn (string $line) => str_starts_with($line, "{$command} ") && str_contains(strtoupper($line), ($this->color)($color)),
    ));
});

it('draws each result in its own colour, and no two of them alike', function () {
    $drawn = [];

    foreach (GutterMark::cases() as $mark) {
        // After the first of them, since a dump names a path by when it was first seen in it.
        $drawn[$mark->name] = ($this->drawn)(function (CommandBuffer $buffer) use ($mark): void {
            $this->shapes->result($buffer, GutterMark::BINARY_SAME, 0.0, 0.0);
            $this->shapes->result($buffer, $mark, 0.0, 0.0);
        });
        $inColor = array_filter($drawn[$mark->name], fn (string $line) => str_contains(strtoupper($line), ($this->color)($mark->color())));

        expect($inColor)->not->toBe([], $mark->name);
    }

    expect(array_unique($drawn, SORT_REGULAR))->toHaveCount(count(GutterMark::cases()));
});

it('strikes the equals sign out for a difference, and for nothing else', function () {
    $strokes = fn (GutterMark $mark) => ($this->count)(
        ($this->drawn)(fn (CommandBuffer $buffer) => $this->shapes->result($buffer, $mark, 0.0, 0.0)), 'stroke', $mark->color(),
    );

    expect($strokes(GutterMark::DIFFERENT))->toBe(2)
        ->and($strokes(GutterMark::BINARY_SAME))->toBe(1)
        ->and($strokes(GutterMark::RULES_SAME))->toBe(1)
        ->and($strokes(GutterMark::UNIMPORTANT))->toBe(1);
});

it('draws an expander that points down or to the right, and three dots while a folder is read', function () {
    $expander = fn (Expander $expander) => ($this->drawn)(fn (CommandBuffer $buffer) => $this->shapes->expander($buffer, $expander, 0.0, 0.0));

    expect(($this->count)($expander(Expander::OPEN), 'fill', 'expander'))->toBe(1)
        ->and(($this->count)($expander(Expander::CLOSED), 'fill', 'expander'))->toBe(1)
        ->and(($this->count)($expander(Expander::BUSY), 'fill-rect', 'expander'))->toBe(3);
});

it('fills a folder in the colours of what is beneath it, side by side', function () {
    $folder = fn (Mark $mark) => ($this->drawn)(fn (CommandBuffer $buffer) => $this->shapes->mark($buffer, $mark, 0.0, 0.0));
    $plain = $folder(new Mark(true));
    $both = $folder(new Mark(true, colors: ['newer', 'orphan']));
    $clips = fn (array $drawn) => count(array_filter($drawn, fn (string $line) => str_starts_with($line, 'clip-rect')));

    expect(($this->count)($plain, 'fill', 'folder'))->toBe(1)
        ->and($clips($plain))->toBe(0)
        ->and(($this->count)($both, 'fill', 'newer'))->toBe(1)
        ->and(($this->count)($both, 'fill', 'orphan'))->toBe(1)
        ->and($clips($both))->toBe(2);
});

it('leaves a folder hollow while some of it is unknown, with its colours around it', function () {
    $drawn = ($this->drawn)(fn (CommandBuffer $buffer) => $this->shapes->mark($buffer, new Mark(true, colors: ['newer'], isHollow: true), 0.0, 0.0));

    expect(($this->count)($drawn, 'fill', 'newer'))->toBe(0)
        ->and(($this->count)($drawn, 'stroke', 'newer'))->toBe(1);
});

it('shows the back of an open folder behind its front', function () {
    $fills = fn (bool $isOpen) => count(array_filter(
        ($this->drawn)(fn (CommandBuffer $buffer) => $this->shapes->mark($buffer, new Mark(true, $isOpen), 0.0, 0.0)),
        fn (string $line) => str_starts_with($line, 'fill '),
    ));

    expect($fills(true))->toBe(2)->and($fills(false))->toBe(1);
});

it('marks a link and an error on a file, and draws nothing for a plain one', function () {
    $mark = fn (Mark $mark) => ($this->drawn)(fn (CommandBuffer $buffer) => $this->shapes->mark($buffer, $mark, 0.0, 0.0));
    $plain = $mark(new Mark(false));

    expect(array_filter($plain, fn (string $line) => preg_match('/^(fill|stroke)/', $line) === 1))->toBe([])
        ->and(($this->count)($mark(new Mark(false, isLink: true)), 'stroke', 'link-mark'))->toBe(1)
        ->and(($this->count)($mark(new Mark(false, hasError: true)), 'stroke', 'error-mark'))->toBe(1);
});

it('draws two panes with lines of text in them', function () {
    $drawn = ($this->drawn)(fn (CommandBuffer $buffer) => $this->shapes->panes($buffer, 0.0, 0.0));

    // The outline and four lines of each, and the inside of each.
    expect(($this->count)($drawn, 'fill-rect', 'pane-outline'))->toBe(10)
        ->and(($this->count)($drawn, 'fill-rect', 'pane'))->toBe(2);
});

it('turns the arrow of the sorted column around with the order', function () {
    $arrow = fn (bool $descending) => (string) tap(new CommandDump, function (CommandDump $dump) use ($descending): void {
        $this->shapes->sorted($buffer = new CommandBuffer, $descending, 0.0, 0.0);
        $this->shapes->sorted($buffer, false, 0.0, 0.0);
        $buffer->finish()->play($dump);
    });

    // A dump names each path by when it was first seen, so the same path twice has one name.
    expect($arrow(false))->not->toContain('path:1')
        ->and($arrow(true))->toContain('path:1');
});
