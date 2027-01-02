<?php

use App\Text\Document;
use App\Text\Comparison;
use App\Text\Editing\EditState;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\Position;
use App\Text\Editing\StepName;
use App\Text\ReadOnlyDocument;
use App\Text\Saving\TextFile;
use App\Text\Saving\TextPair;
use App\Text\Side;
use Tests\Fixtures\EditedPairs;

it('replaces a match in one step', function () {
    $editing = EditedPairs::aligned(['a one b|a b']);
    $caret = $editing->replace(Side::LEFT, Position::inLine(0, 2), Position::inLine(0, 5), 'two!');

    expect(EditedPairs::rows($editing))->toBe(['a two! b|a b'])
        ->and($caret)->toEqual(Position::inLine(0, 6))
        ->and($editing->undoName())->toBe(StepName::REPLACE);

    $editing->undo();
    expect(EditedPairs::rows($editing))->toBe(['a one b|a b'])->and($editing->canUndo())->toBeFalse();
});

it('gives lines of both sides another text in one step, and compares their rows again', function () {
    $editing = EditedPairs::aligned(['a|a', 'b|c', '~|b', 'd|d', 'b|x']);
    $before = EditedPairs::snapshot($editing);
    $changed = $editing->replaceAll(['LEFT' => [1, 3], 'RIGHT' => [2]], fn (string $text) => strtr($text, ['b' => 'c']));

    expect($changed)->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe(['a|a', 'c|c', '~|c', 'd|d', 'c|x'])
        ->and(EditedPairs::fault($editing))->toBeNull()
        ->and($editing->editState(Side::LEFT, 1))->toBe(EditState::EDITED)
        ->and($editing->editState(Side::LEFT, 2))->toBe(EditState::UNCHANGED)
        ->and($editing->unsavedSides())->toBe([Side::LEFT, Side::RIGHT])
        ->and($editing->undoName())->toBe(StepName::REPLACE_ALL);

    $after = EditedPairs::snapshot($editing);
    $editing->undo();
    expect(EditedPairs::snapshot($editing))->toBe($before)->and($editing->canUndo())->toBeFalse();

    $editing->redo();
    expect(EditedPairs::snapshot($editing))->toBe($after);
});

it('leaves no step when nothing comes out differently', function () {
    $editing = EditedPairs::aligned(['a|a']);

    expect($editing->replaceAll(['LEFT' => [0]], fn (string $text) => $text))->toBeFalse()
        ->and($editing->replaceAll(['LEFT' => []], fn () => 'x'))->toBeFalse()
        ->and($editing->canUndo())->toBeFalse();
});

it('changes neither side when one of them cannot be edited', function () {
    $damaged = Document::fromBytes("a\n\xFF\xFE\xFD a", App\Text\Encoding::UTF_8);
    $file = fn (string $name) => new TextFile(sys_get_temp_dir()."/codecompare-{$name}-not-there.txt", null);
    $editing = new EditableComparison(new TextPair(Comparison::of(Document::fromBytes("a\nb"), $damaged), $file('one'), $file('two')));

    expect(fn () => $editing->replaceAll(['LEFT' => [0], 'RIGHT' => [0]], fn () => 'x'))->toThrow(ReadOnlyDocument::class)
        ->and($editing->comparison->left->text())->toBe("a\nb");
});

it('comes out as the same edits one by one would, between other edits and with any endings', function (int $seed) {
    mt_srand($seed);
    $text = function (): string {
        $endings = mt_rand(0, 1) === 0 ? ["\n"] : ["\n", "\r", "\r\n"];

        return implode('', array_map(fn () => ['ab', 'b', 'a', 'cab', ''][mt_rand(0, 4)].$endings[array_rand($endings)], range(1, 40))).'ab';
    };
    [$left, $right] = [$text(), $text()];
    $make = function () use ($left, $right): EditableComparison {
        $editing = EditedPairs::of($left, $right);
        $editing->insertLineAfter(Side::LEFT, Position::inLine(5));
        $editing->insert(Side::LEFT, Position::inLine(9), 'a');

        return $editing;
    };
    $swap = fn (string $line) => str_replace('b', '', strtr($line, ['ab' => 'ba']));
    $lines = [];

    foreach (Side::cases() as $side) {
        $lines[$side->name] = array_keys(array_filter(iterator_to_array($make()->comparison->document($side)->texts(), false), fn (string $line) => $swap($line) !== $line));
    }

    $editing = $make();
    $before = EditedPairs::snapshot($editing);
    $editing->replaceAll($lines, $swap);

    $texts = fn (Side $side) => iterator_to_array($editing->comparison->document($side)->texts(), false);
    $expected = fn (Side $side) => array_map($swap, iterator_to_array($make()->comparison->document($side)->texts(), false));
    $bytes = $editing->comparison->left->toBytes();

    expect($texts(Side::LEFT))->toBe($expected(Side::LEFT))
        ->and($texts(Side::RIGHT))->toBe($expected(Side::RIGHT))
        ->and(EditedPairs::fault($editing))->toBeNull()
        // What is saved is read back as the same lines.
        ->and(array_column(Document::fromBytes($bytes)->lines(), 'text'))->toBe($texts(Side::LEFT));

    $after = EditedPairs::snapshot($editing);
    $editing->undo();
    expect(EditedPairs::snapshot($editing))->toBe($before);
    $editing->redo();
    expect(EditedPairs::snapshot($editing))->toBe($after);
})->with(range(1, 30));
