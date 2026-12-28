<?php

use App\Text\Document;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\Position;
use App\Text\Settings;
use App\Text\Side;
use Random\Randomizer;
use Tests\Fixtures\Alignments;
use Tests\Fixtures\EditedPairs;

/**
 * A place on a side: mostly in a line, sometimes on a gap, sometimes below the last row.
 */
function somewhere(EditableComparison $editing, Side $side, Randomizer $random): Position
{
    $comparison = $editing->comparison;
    $row = $random->getInt(0, count($comparison) + ($random->getInt(0, 9) === 0 ? 2 : -1));

    if ($row >= count($comparison) || ! $comparison->row($row)->has($side)) {
        return Position::onGap($row);
    }

    $line = $comparison->row($row)->line($side);
    $text = $comparison->document($side)->line($line)->text;
    $offset = match ($random->getInt(0, 3)) {
        0 => 0,
        1 => strlen($text),
        default => strlen(mb_strcut($text, 0, $random->getInt(0, strlen($text)), 'UTF-8')),
    };

    return Position::inLine($line, $offset);
}

/**
 * One command, chosen by the seed, or an undo or a redo.
 */
function doSomething(EditableComparison $editing, Randomizer $random): void
{
    $side = $random->getInt(0, 1) === 0 ? Side::LEFT : Side::RIGHT;
    $texts = ['x', ' ', 'é', "\n", "one\ntwo", "one\ntwo\n", "\r\nthree\r\n", "\n\n\n", "\r", "four\r\rfive\r", '$value1 = 1;'];
    $text = $texts[$random->getInt(0, count($texts) - 1)];
    $at = somewhere($editing, $side, $random);
    $until = $random->getInt(0, 2) === 0 ? somewhere($editing, $side, $random) : null;
    $row = $random->getInt(0, count($editing->comparison) - 1);
    $rows = range($row, min(count($editing->comparison) - 1, $row + $random->getInt(0, 6)));

    match ($random->getInt(0, 22)) {
        0, 1 => $editing->insert($side, $at, $text, $until),
        2 => $editing->breakLine($side, $at, $until),
        3 => $editing->tab($side, $at, $until),
        4 => $editing->paste($side, $at, $text, $until),
        5 => pasteAligned($editing, $side, $at, $text),
        6 => $editing->delete($side, $at, somewhere($editing, $side, $random)),
        7 => $editing->cut($side, $at, somewhere($editing, $side, $random)),
        8 => $editing->deleteBefore($side, $at),
        9 => $editing->deleteAfter($side, $at),
        10 => $editing->deleteLine($side, $at),
        11 => $random->getInt(0, 1) === 0 ? $editing->deleteToLineStart($side, $at) : $editing->deleteToLineEnd($side, $at),
        12 => $editing->deleteWord($side, $at),
        13 => $random->getInt(0, 1) === 0 ? $editing->deleteToWordStart($side, $at) : $editing->deleteToWordEnd($side, $at),
        14 => $random->getInt(0, 1) === 0 ? $editing->insertLineBefore($side, $at) : $editing->insertLineAfter($side, $at),
        15 => $random->getInt(0, 1) === 0 ? $editing->indent($side, $rows) : $editing->unindent($side, $rows),
        16 => $editing->deleteRows($side, $rows),
        17, 18 => $editing->copy($side, $rows),
        19 => $editing->copySection($side, $row),
        20, 21 => $editing->undo(),
        22 => $editing->redo(),
    };
}

/**
 * Paste, and align the rows of it when there is something to align.
 */
function pasteAligned(EditableComparison $editing, Side $side, Position $at, string $text): void
{
    $editing->paste($side, $at, $text);
    $pending = $editing->pasteAlignment();

    if (! is_null($pending)) {
        expect($editing->apply($pending->find()))->toBeTrue();
    }
}

/**
 * A pair made from a seed. Now and then each line of a side gets an ending of its own.
 */
function randomPair(Randomizer $random, Settings $settings): EditableComparison
{
    $left = Alignments::randomLines($random, 14, 5);
    $right = Alignments::edited($random, $left, 5);
    $ending = fn () => ["\n", "\r\n", "\r"][$random->getInt(0, 2)];
    $file = function (array $lines) use ($random, $ending) {
        $one = $random->getInt(0, 1) === 0 ? $ending() : null;

        return implode('', array_map(fn (string $line) => $line.($one ?? $ending()), $lines));
    };

    return EditedPairs::of($file($left), $file($right), $settings);
}

it('comes back to the start when everything is undone, and to the end when it is redone', function (int $seed, Settings $settings) {
    $random = Alignments::seeded($seed);

    for ($round = 0; $round < 25; $round++) {
        $editing = randomPair($random, $settings);
        $start = EditedPairs::snapshot($editing);

        for ($command = 0; $command < 30; $command++) {
            doSomething($editing, $random);

            expect(EditedPairs::fault($editing))->toBeNull();

            foreach (Side::cases() as $side) {
                $document = $editing->comparison->document($side);

                expect(Document::fromBytes($document->toBytes(), $document->encoding)->lines())->toEqual($document->lines());
            }
        }

        while ($editing->canRedo()) {
            $editing->redo();
        }

        $states = [EditedPairs::snapshot($editing)];

        while ($editing->canUndo()) {
            $editing->undo();
            array_unshift($states, EditedPairs::snapshot($editing));
        }

        expect($states[0])->toBe($start)
            ->and($editing->unsavedSides())->toBe([]);

        foreach (array_slice($states, 1) as $state) {
            $editing->redo();

            expect(EditedPairs::snapshot($editing))->toBe($state);
        }

        expect($editing->canRedo())->toBeFalse();
    }
})->with([1, 2, 3, 4])->with([
    'the defaults' => [new Settings],
    'line endings compared, orphans important' => [new Settings(compareLineEndings: true, orphansAlwaysImportant: true)],
]);

it('says what insert and delete do to the text alone, as a plain string would', function () {
    $random = Alignments::seeded(99);
    $offset = function (EditableComparison $editing, Position $at): int {
        $before = array_slice($editing->comparison->left->lines(), 0, $at->line);

        return array_sum(array_map(fn ($line) => strlen($line->text) + 1, $before)) + $at->offset;
    };

    for ($round = 0; $round < 400; $round++) {
        $editing = EditedPairs::of(
            implode("\n", $lines = Alignments::randomLines($random, 8, 3)),
            implode("\n", Alignments::edited($random, $lines, 4)),
        );
        $text = $editing->comparison->left->toBytes();
        $places = [];

        while (count($places) < 2) {
            $place = somewhere($editing, Side::LEFT, $random);

            if (! $place->isOnGap()) {
                $places[] = $place;
            }
        }

        $offsets = array_map(fn (Position $at) => $offset($editing, $at), $places);
        $new = ["\n", 'x', "x\ny", "\n\nx\n", ''][$random->getInt(0, 4)];

        expect($editing->text(Side::LEFT, ...$places))->toBe(substr($text, min($offsets), max($offsets) - min($offsets)));

        $caret = $editing->insert(Side::LEFT, $places[0], $new, $places[1]);

        expect($editing->comparison->left->toBytes())->toBe(substr($text, 0, min($offsets)).$new.substr($text, max($offsets)))
            ->and($offset($editing, $caret))->toBe(min($offsets) + strlen($new));
    }
});
