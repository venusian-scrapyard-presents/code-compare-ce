<?php

use App\Text\Document;
use App\Text\Keeping\LineBlocks;
use App\Text\Keeping\PrivateCopy;
use App\Text\Line;
use App\Text\LineEnding;
use App\Text\Viewing\Ruler;

/**
 * A text of many lines with every ending, empty ones and long ones, from a seed.
 */
function textWithEndings(int $seed, int $lines): string
{
    mt_srand($seed);
    $text = '';

    for ($number = 0; $number < $lines; $number++) {
        $text .= ['', "line {$number}", "\tü {$number}", str_repeat('x', 40)][mt_rand(0, 3)].["\n", "\r\n", "\r", "\r\r\n", "\n\n"][mt_rand(0, 4)];
    }

    return $text.['', 'the end'][mt_rand(0, 1)];
}

it('has the lines that splitting the whole text gives, whatever the size of a block', function (int $seed) {
    $text = textWithEndings($seed, 70);
    $lines = Document::split($text);

    foreach ([1, 2, 3, 7, 128] as $size) {
        $blocks = LineBlocks::of($text, $size, most: 2);
        $given = array_map($blocks->line(...), range(0, $blocks->count - 1));

        expect($given)->toEqual($lines)
            ->and(iterator_to_array($blocks->textsOf(3, $blocks->count - 5), false))->toBe(array_map(fn (Line $line) => $line->text, array_slice($lines, 3, -2)))
            ->and(implode('', [...$blocks->pieces(0, $blocks->count)]))->toBe($text)
            ->and(implode('', [...$blocks->pieces(2, 9)]))->toBe(implode('', array_map(fn (Line $line) => $line->text.$line->ending->value, array_slice($lines, 2, 9))));
    }
})->with(range(1, 12));

it('counts how many lines end in each style', function (int $seed) {
    $text = textWithEndings($seed, 50);
    $counted = [];

    foreach (Document::split($text) as $line) {
        if ($line->ending !== LineEnding::NONE) {
            $style = $line->ending->style()->value;
            $counted[$style] = ($counted[$style] ?? 0) + 1;
        }
    }

    expect(LineBlocks::of($text, 4)->styles)->toEqualCanonicalizing($counted);
})->with(range(1, 12));

it('has one empty line for an empty text, and one more after a last ending', function () {
    expect(LineBlocks::of('')->count)->toBe(1)
        ->and(LineBlocks::of("a\nb\n", 2)->count)->toBe(3)
        ->and(LineBlocks::of("a\nb\n", 2)->line(2))->toEqual(new Line(''));
});

it('gives the same object for a line that someone still has, though its block was let go of', function () {
    $blocks = LineBlocks::of(implode("\n", range(0, 99)), 5, most: 2);
    $line = $blocks->line(7);
    array_map($blocks->line(...), range(20, 90));

    expect($blocks->line(7))->toBe($line)->and($blocks->line(8)->text)->toBe('8');
});

it('holds no more blocks than it may', function () {
    $blocks = LineBlocks::of(implode("\n", range(0, 999)), 10, most: 3);
    $seen = new WeakMap;

    foreach (range(0, 999) as $number) {
        $seen[$blocks->line($number)] = true;
    }

    // Three that are held, and the one that was asked for last may be one more.
    expect(count($seen))->toBeLessThanOrEqual(40);
});

it('says how wide the widest line is without looking at every block', function (int $tabStop) {
    $text = str_repeat("short\n", 30).str_repeat("\t", 6)."x\n".str_repeat("short\n", 30).str_repeat('w', 33)."\n".'日本語日本語';
    $texts = array_map(fn (Line $line) => $line->text, Document::split($text));

    expect(LineBlocks::of($text, 4)->widest(new Ruler(tabStop: $tabStop)))->toBe(new Ruler(tabStop: $tabStop)->widest($texts));
})->with([2, 4, 8]);

it('finds the whole blocks both texts begin with, and never the last', function () {
    $one = LineBlocks::of(implode("\n", range(0, 20)), 4);

    expect($one->sharedStart(LineBlocks::of(implode("\n", range(0, 20)), 4)))->toBe(20)
        ->and($one->sharedStart(LineBlocks::of(implode("\n", [...range(0, 9), 'other', ...range(11, 20)]), 4)))->toBe(8)
        ->and($one->sharedStart(LineBlocks::of('x', 4)))->toBe(0);
});

it('keeps a long text in a file of its own, which goes with the one that owns it', function () {
    $files = fn (): array => glob(sys_get_temp_dir().'/codecompare-text-*');
    $before = $files();
    $blocks = LineBlocks::of(implode("\n", range(0, 99)), 10, inMemory: 50);
    [$file] = array_values(array_diff($files(), $before));

    expect(fileperms($file) & 0777)->toBe(0600)->and($blocks->line(42)->text)->toBe('42');

    // One that only reads leaves the file where it is.
    $reader = unserialize(serialize($blocks));
    expect($reader->line(99)->text)->toBe('99');
    unset($reader);
    expect(file_exists($file))->toBeTrue();

    $blocks->giveAway();
    $handedOver = serialize($blocks);
    unset($blocks);
    expect(file_exists($file))->toBeTrue();

    $owner = unserialize($handedOver);
    expect($owner->line(7)->text)->toBe('7');
    unset($owner);
    expect(file_exists($file))->toBeFalse();
});

it('sweeps away the files that were left behind, and none that is in use or young', function () {
    $files = array_map(fn (int $age): string => tap(tempnam(sys_get_temp_dir(), 'codecompare-text-'), fn (string $file) => touch($file, 1_000_000 - $age)), [7_200, 7_200, 60]);
    $inUse = fopen($files[1], 'r');
    flock($inUse, LOCK_SH);
    PrivateCopy::sweep(1_000_000);

    expect(array_map(file_exists(...), $files))->toBe([false, true, true]);

    fclose($inUse);
    array_map(unlink(...), array_slice($files, 1));
});
