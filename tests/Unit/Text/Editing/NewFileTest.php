<?php

use App\Text\Editing\EditableComparison;
use App\Text\Editing\Position;
use App\Text\Encoding;
use App\Text\Saving\FileChange;
use App\Text\Saving\OpenedPair;
use App\Text\Saving\PairSource;
use App\Text\Saving\SaveFailed;
use App\Text\Saving\SaveOutcome;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\EditedPairs;

/*
 * A side that has no file: the other side of a file that is in one folder only.
 */

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->open = fn (string $left): EditableComparison => new EditableComparison(
        OpenedPair::read(new PairSource($this->files->write($left, 'left.txt'), ''))->pair,
    );
    $this->all = fn (EditableComparison $editing) => array_keys($editing->comparison->rows());
});

afterEach(function () {
    $this->files->remove();
});

it('can be typed into, and has nothing to save until then', function () {
    $editing = ($this->open)("a\nb\n");
    expect($editing->isReadOnly(Side::RIGHT))->toBeFalse()
        ->and($editing->isModified(Side::RIGHT))->toBeFalse()
        ->and($editing->checkFile(Side::RIGHT))->toBe(FileChange::NONE);

    $editing->insert(Side::RIGHT, Position::onGap(0), 'x');
    expect($editing->isModified(Side::RIGHT))->toBeTrue()
        ->and(EditedPairs::fault($editing))->toBeNull();

    $editing->undo();
    expect($editing->isModified(Side::RIGHT))->toBeFalse()
        ->and($editing->comparison->right->toBytes())->toBe('');
});

it('cannot be saved before it has a place, and no file comes of trying', function () {
    $editing = ($this->open)("a\n");
    $editing->copy(Side::LEFT, ($this->all)($editing));

    expect(fn () => $editing->save(Side::RIGHT))->toThrow(SaveFailed::class)
        ->and($editing->isModified(Side::RIGHT))->toBeTrue();

    $path = $this->files->at('new.txt');
    expect($editing->saveAs(Side::RIGHT, $path))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($path))->toBe("a\n");
});

it('has a file only once it is saved at the place it was given', function () {
    $editing = ($this->open)("a\nb\n");
    $path = $this->files->at('right.txt');
    $editing->placeAt(Side::RIGHT, $path);
    $editing->copy(Side::LEFT, ($this->all)($editing));

    expect($editing->path(Side::RIGHT))->toBe($path)
        ->and(file_exists($path))->toBeFalse()
        ->and($editing->save(Side::RIGHT))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($path))->toBe("a\nb\n")
        ->and($editing->isModified(Side::RIGHT))->toBeFalse()
        ->and($editing->checkFile(Side::RIGHT))->toBe(FileChange::NONE);
});

it('does not write over a file that another program made at its place meanwhile', function () {
    $editing = ($this->open)("a\n");
    $path = $this->files->at('right.txt');
    $editing->placeAt(Side::RIGHT, $path);
    $editing->copy(Side::LEFT, ($this->all)($editing));
    $this->files->write('theirs', 'right.txt');

    expect($editing->save(Side::RIGHT))->toBe(SaveOutcome::CHANGED_ON_DISK)
        ->and(file_get_contents($path))->toBe('theirs')
        ->and($editing->save(Side::RIGHT, [SaveOutcome::CHANGED_ON_DISK]))->toBe(SaveOutcome::SAVED);
});

it('cannot be edited at a place where nothing can be written', function () {
    $editing = ($this->open)("a\n");
    $editing->placeAt(Side::RIGHT, $this->files->at('gone/right.txt'));

    expect($editing->isReadOnly(Side::RIGHT))->toBeTrue();
});

it('keeps the file of a side that has one', function () {
    $editing = ($this->open)("a\n");
    $path = $editing->path(Side::LEFT);

    expect(fn () => $editing->placeAt(Side::LEFT, $this->files->at('other.txt')))->toThrow(LogicException::class)
        ->and($editing->path(Side::LEFT))->toBe($path);
});

it('becomes the same file, byte for byte, when all of the other is copied', function (string $bytes, Encoding $encoding) {
    $editing = ($this->open)($bytes);
    $path = $this->files->at('right.txt');
    $editing->placeAt(Side::RIGHT, $path);
    $editing->copy(Side::LEFT, ($this->all)($editing));
    $editing->save(Side::RIGHT);

    expect(file_get_contents($path))->toBe($bytes)
        ->and($editing->comparison->right->encoding)->toBe($encoding)
        ->and(EditedPairs::fault($editing))->toBeNull();
})->with([
    'UNIX' => ["a\nb\n", Encoding::UTF_8],
    'no final newline' => ["a\nb", Encoding::UTF_8],
    'Windows endings and a mark' => ["\xEF\xBB\xBFa\r\n\r\nb\r\n", Encoding::UTF_8],
    'old Mac endings' => ["a\r\rb\r", Encoding::UTF_8],
    'Windows-1252' => ["caf\xE9\r\n", Encoding::WINDOWS_1252],
    'UTF-16' => ["\xFF\xFEa\0\r\0\n\0", Encoding::UTF_16LE],
]);

it('stays without a file when both sides are read again', function () {
    $editing = ($this->open)("a\n");
    $path = $this->files->at('right.txt');
    $editing->placeAt(Side::RIGHT, $path);
    $editing->copy(Side::LEFT, ($this->all)($editing));
    $opened = OpenedPair::read($editing->source());

    expect($opened->pair)->not->toBeNull()
        ->and($editing->reload($opened->pair))->toBeTrue()
        ->and($editing->path(Side::RIGHT))->toBe($path)
        ->and($editing->isReadOnly(Side::RIGHT))->toBeFalse()
        ->and($editing->isModified(Side::RIGHT))->toBeFalse()
        ->and($editing->comparison->right->toBytes())->toBe('');
});

it('is read when both sides are, once there is a file at its place', function () {
    $editing = ($this->open)("a\n");
    $editing->placeAt(Side::RIGHT, $this->files->at('right.txt'));
    $this->files->write("theirs\n", 'right.txt');
    $editing->reload(OpenedPair::read($editing->source())->pair);

    expect($editing->comparison->right->toBytes())->toBe("theirs\n");
});
