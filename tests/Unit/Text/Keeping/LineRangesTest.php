<?php

use App\Text\Document;
use App\Text\Keeping\LineBlocks;
use App\Text\Keeping\LineRanges;
use App\Text\Line;
use App\Text\LineEnding;

it('holds what a plain list of the lines would, after any edits', function (int $seed) {
    mt_srand($seed);
    $text = implode("\n", array_map(fn (int $number) => "line {$number}", range(0, 59)));
    $ranges = new LineRanges(LineBlocks::of($text, 7, most: 3));
    $list = Document::split($text);

    for ($edit = 0; $edit < 120; $edit++) {
        $from = mt_rand(0, count($list));
        $count = min(count($list) - $from, mt_rand(0, 6));
        $lines = array_map(fn (int $number) => new Line("edit {$edit}.{$number}", LineEnding::UNIX), range(1, mt_rand(0, 4)));
        $lines = count($list) - $count + count($lines) === 0 || mt_rand(0, 3) === 0 ? [new Line("edit {$edit}")] : $lines;
        array_splice($list, $from, $count, $lines);
        $ranges->splice($from, $count, $lines);

        $at = mt_rand(0, count($list) - 1);
        expect($ranges->count())->toBe(count($list))
            ->and($ranges->line($at))->toEqual($list[$at])
            ->and($ranges->line(count($list)))->toBeNull()
            ->and($ranges->line(-1))->toBeNull();
    }

    $texts = array_map(fn (Line $line) => $line->text, $list);

    expect($ranges->slice(0, count($list)))->toEqual($list)
        ->and($ranges->slice(5, 11))->toEqual(array_slice($list, 5, 11))
        ->and(iterator_to_array($ranges->texts(0, count($list)), false))->toBe($texts)
        ->and(iterator_to_array($ranges->texts(9, 13), false))->toBe(array_slice($texts, 9, 13))
        ->and(implode('', iterator_to_array($ranges->pieces(), false)))->toBe(implode('', array_map(fn (Line $line) => $line->text.$line->ending->value, $list)));

    foreach ($ranges->putIn() as $number => $line) {
        expect($list[$number])->toBe($line);
    }

    expect(count(iterator_to_array($ranges->putIn())))->toBe(count(array_filter($texts, fn (string $text) => str_starts_with($text, 'edit'))));
})->with(range(1, 25));

it('is not changed by edits to a copy', function () {
    $ranges = new LineRanges(LineBlocks::of("a\nb\nc"));
    $copy = clone $ranges;
    $copy->splice(1, 1, [new Line('x', LineEnding::UNIX)]);

    expect($ranges->line(1)->text)->toBe('b')->and($copy->line(1)->text)->toBe('x');
});

it('says that two texts begin alike no further than the first edit', function () {
    $text = implode("\n", range(0, 50));
    [$one, $other] = [new LineRanges(LineBlocks::of($text, 4)), new LineRanges(LineBlocks::of($text, 4))];
    expect($one->sharedStart($other))->toBe(48);

    $other->splice(13, 1, [new Line('x', LineEnding::UNIX)]);
    expect($one->sharedStart($other))->toBe(13);

    $one->splice(0, 1, [new Line('y', LineEnding::UNIX)]);
    expect($one->sharedStart($other))->toBe(0);
});
