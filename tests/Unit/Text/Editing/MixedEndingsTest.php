<?php

use App\Text\Document;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\EditState;
use App\Text\Editing\Position;
use App\Text\LineResult;
use App\Text\Settings;
use App\Text\Side;
use Tests\Fixtures\EditedPairs;

/**
 * The edit has given these bytes, which are read back as the same lines, and undo and redo go
 * between the two states exactly.
 *
 * @param  array<string, mixed>  $before
 */
function expectEdited(EditableComparison $editing, Side $side, array $before, string $bytes): void
{
    $after = EditedPairs::snapshot($editing);
    $document = $editing->comparison->document($side);

    expect($document->toBytes())->toBe($bytes)
        ->and(Document::fromBytes($bytes)->lines())->toEqual($document->lines())
        ->and(EditedPairs::fault($editing))->toBeNull();

    $editing->undo();

    expect(EditedPairs::snapshot($editing))->toBe($before)
        ->and($editing->canUndo())->toBeFalse()
        ->and($editing->isModified($side))->toBeFalse();

    $editing->redo();

    expect(EditedPairs::snapshot($editing))->toBe($after);
}

it('changes an ending in the step of a delete, and marks the line as edited', function (string $bytes, int $line, string $after, int $changed) {
    $editing = EditedPairs::of($bytes, $bytes);
    $before = EditedPairs::snapshot($editing);
    $editing->deleteLine(Side::LEFT, Position::inLine($line));

    expect($editing->editState(Side::LEFT, $changed))->toBe(EditState::EDITED)
        ->and($editing->editState(Side::LEFT, 0))->toBe(EditState::UNCHANGED);

    expectEdited($editing, Side::LEFT, $before, $after);
})->with([
    'the line above, in a file of LF' => ["z\na\rb\n\nc", 2, "z\na\n\nc", 1],
    'the line below, in a file of CR' => ["a\rb\n\nc", 1, "a\r\rc", 1],
    'the line above an empty line with CR LF' => ["z\na\rb\n\r\nc", 2, "z\na\n\r\nc", 1],
    'several lines above' => ["z\na\r\rb\n\nc", 3, "z\na\n\n\nc", 1],
    'several lines below' => ["a\rb\n\n\nc", 1, "a\r\r\rc", 2],
]);

it('changes an ending in the step of a copy across with line endings compared', function (string $left, string $right, string $after, int $changed) {
    $editing = EditedPairs::of($left, $right, new Settings(compareLineEndings: true));
    $row = $editing->comparison->rowOf(Side::RIGHT, 2);
    $before = EditedPairs::snapshot($editing);

    expect($editing->comparison->row($row)->left)->toBe(2);

    $editing->copy(Side::LEFT, [$row]);

    expect($editing->editState(Side::RIGHT, $changed))->toBe(EditState::EDITED);

    expectEdited($editing, Side::RIGHT, $before, $after);
})->with([
    'the line above, in a file of LF' => ["z\na\n\nc", "z\na\rx\nc", "z\na\n\nc", 1],
    'the copied line, in a file of CR' => ["z\ra\n\nc", "z\ra\rx\rc", "z\ra\r\rc", 2],
]);

it('compares a row outside the edit again when its ending changed', function () {
    $editing = EditedPairs::of("z\na\nb\n\nc", "z\na\rb\n\nc", new Settings(compareLineEndings: true));

    expect($editing->comparison->row(1)->result)->toBe(LineResult::IMPORTANT);

    $editing->deleteLine(Side::RIGHT, Position::inLine(2));

    expect($editing->comparison->row(1)->result)->toBe(LineResult::SAME)
        ->and($editing->comparison->right->toBytes())->toBe("z\na\n\nc");
});

it('reaches the line whose ending changes over the gaps between', function () {
    $editing = EditedPairs::aligned(['z|z', 'a|a', '~|1', 'b|2', '~|3', '|', 'c|c'], ending: "\r");
    $before = EditedPairs::snapshot($editing);
    $editing->insert(Side::LEFT, Position::inLine(2), "x\ny\n", Position::inLine(4));

    expect($editing->comparison->left->toBytes())->toBe("z\ra\rx\ny\nc")
        ->and(EditedPairs::fault($editing))->toBeNull();

    $editing->insert(Side::LEFT, Position::inLine(4), "\n");
    $editing->delete(Side::LEFT, Position::inLine(2), Position::inLine(4));

    expect($editing->comparison->left->toBytes())->toBe("z\ra\r\rc")
        ->and(EditedPairs::fault($editing))->toBeNull();

    $editing->undo();
    $editing->undo();
    $editing->undo();

    expect(EditedPairs::snapshot($editing))->toBe($before);
});
