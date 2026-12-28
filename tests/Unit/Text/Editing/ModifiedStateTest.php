<?php

use App\Text\Editing\EditableComparison;
use App\Text\Editing\EditState;
use App\Text\Editing\Position;
use App\Text\Saving\PairSource;
use App\Text\Saving\SaveOutcome;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->editing = new EditableComparison(new PairSource(
        $this->files->write("a\nb\nc\n", 'left.txt'),
        $this->files->write("a\nx\nc\n", 'right.txt'),
    )->read());
    $this->states = fn (Side $side) => array_map(
        fn (int $line) => $this->editing->editState($side, $line),
        array_keys($this->editing->comparison->document($side)->lines()),
    );
});

afterEach(function () {
    $this->files->remove();
});

it('is modified on the side that was edited only', function () {
    expect($this->editing->unsavedSides())->toBe([]);

    $this->editing->copy(Side::LEFT, [1]);

    expect($this->editing->isModified(Side::RIGHT))->toBeTrue()
        ->and($this->editing->isModified(Side::LEFT))->toBeFalse()
        ->and($this->editing->unsavedSides())->toBe([Side::RIGHT]);

    $this->editing->insert(Side::LEFT, Position::inLine(0), 'z');

    expect($this->editing->unsavedSides())->toBe([Side::LEFT, Side::RIGHT]);
});

it('marks the lines an edit made, and no line it only moved', function () {
    $this->editing->insert(Side::LEFT, Position::inLine(0, 1), "\nnew");

    expect(($this->states)(Side::LEFT))->toBe([EditState::UNCHANGED, EditState::EDITED, EditState::UNCHANGED, EditState::UNCHANGED, EditState::UNCHANGED])
        ->and(($this->states)(Side::RIGHT))->toBe(array_fill(0, 4, EditState::UNCHANGED));
});

it('turns edited lines into saved ones, and edited again when they are edited again', function () {
    $this->editing->insert(Side::LEFT, Position::inLine(1, 1), '1');

    expect($this->editing->save(Side::LEFT))->toBe(SaveOutcome::SAVED)
        ->and($this->editing->isModified(Side::LEFT))->toBeFalse()
        ->and(($this->states)(Side::LEFT))->toBe([EditState::UNCHANGED, EditState::SAVED, EditState::UNCHANGED, EditState::UNCHANGED]);

    $this->editing->insert(Side::LEFT, Position::inLine(1, 2), '2');

    expect(($this->states)(Side::LEFT)[1])->toBe(EditState::EDITED)
        ->and($this->editing->isModified(Side::LEFT))->toBeTrue();
});

it('is unmodified again when undo comes back to the text as read', function () {
    $this->editing->insert(Side::LEFT, Position::inLine(1, 1), '1');
    $this->editing->breakLine(Side::LEFT, Position::inLine(0, 0));
    $this->editing->undo();
    $this->editing->undo();

    expect($this->editing->isModified(Side::LEFT))->toBeFalse()
        ->and(($this->states)(Side::LEFT))->toBe(array_fill(0, 4, EditState::UNCHANGED));
});

it('is modified when undo goes back past a save, and not when redo comes back to it', function () {
    $this->editing->insert(Side::LEFT, Position::inLine(1, 1), '1');
    $this->editing->save(Side::LEFT);
    $this->editing->deleteLine(Side::LEFT, Position::inLine(0));
    $this->editing->undo();

    expect($this->editing->isModified(Side::LEFT))->toBeFalse();

    $this->editing->undo();

    expect($this->editing->isModified(Side::LEFT))->toBeTrue()
        ->and($this->editing->comparison->left->line(1)->text)->toBe('b')
        ->and(($this->states)(Side::LEFT))->toBe([EditState::UNCHANGED, EditState::EDITED, EditState::UNCHANGED, EditState::UNCHANGED]);

    $this->editing->redo();

    expect($this->editing->isModified(Side::LEFT))->toBeFalse()
        ->and(($this->states)(Side::LEFT)[1])->toBe(EditState::SAVED);
});

it('stays modified when another edit takes the place of the saved one', function () {
    $this->editing->insert(Side::LEFT, Position::inLine(1, 1), '1');
    $this->editing->save(Side::LEFT);
    $this->editing->undo();
    $this->editing->insert(Side::LEFT, Position::inLine(1, 1), '1');

    expect($this->editing->isModified(Side::LEFT))->toBeTrue();

    $this->editing->undo();

    expect($this->editing->isModified(Side::LEFT))->toBeTrue();
});

it('ends a run of typing with a save, so that undo stops there', function () {
    $at = $this->editing->insert(Side::LEFT, Position::inLine(1, 1), '1');
    $this->editing->save(Side::LEFT);
    $this->editing->insert(Side::LEFT, $at, '2');
    $this->editing->undo();

    expect($this->editing->comparison->left->line(1)->text)->toBe('b1')
        ->and($this->editing->isModified(Side::LEFT))->toBeFalse()
        ->and($this->editing->canUndo())->toBeTrue();
});
