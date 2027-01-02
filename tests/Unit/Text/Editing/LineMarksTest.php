<?php

use App\Text\Editing\EditState;
use App\Text\Editing\LineMarks;
use App\Text\Line;
use App\Text\LineEnding;

beforeEach(function () {
    $this->read = array_map(fn (string $text) => new Line($text, LineEnding::UNIX), ['a', 'b', 'c']);
    $this->marks = new LineMarks;
});

it('tells a line as it was read from one an edit made', function () {
    $made = new Line('b', LineEnding::UNIX);
    $this->marks->made([$made]);

    expect($this->marks->of($this->read[1]))->toBe(EditState::UNCHANGED)
        ->and($this->marks->of($made))->toBe(EditState::EDITED);
});

it('gives only the lines that are not unchanged, and knows when there are none', function () {
    $made = new Line('x');
    expect($this->marks->isClean())->toBeTrue()->and($this->marks->among($this->read))->toBe([]);

    $this->marks->made([$made]);
    expect($this->marks->isClean())->toBeFalse()
        ->and($this->marks->among([$this->read[0], $made, $this->read[2]]))->toBe([1 => EditState::EDITED]);

    $this->marks->taken([$this->read[1], $this->read[2]]);
    $this->marks->saved([$this->read[0], $made]);
    expect($this->marks->among([$this->read[0], $made, $this->read[2]]))->toBe([1 => EditState::SAVED, 2 => EditState::EDITED]);
});

it('takes the lines that were in the file at the last save as saved', function () {
    [$first, $second] = [new Line('x'), new Line('y')];
    $this->marks->made([$first, $second]);
    $this->marks->taken([$this->read[1], $second]);
    $this->marks->saved([$this->read[0], $first, $this->read[2]]);

    expect($this->marks->of($first))->toBe(EditState::SAVED)
        ->and($this->marks->of($second))->toBe(EditState::EDITED)
        ->and($this->marks->of($this->read[0]))->toBe(EditState::UNCHANGED)
        ->and($this->marks->of($this->read[1]))->toBe(EditState::EDITED);

    $this->marks->saved($this->read);

    expect($this->marks->of($first))->toBe(EditState::EDITED)
        ->and($this->marks->of($this->read[1]))->toBe(EditState::UNCHANGED);
});
