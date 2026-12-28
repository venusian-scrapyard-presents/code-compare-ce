<?php

use App\Text\ComparisonResult;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\EditState;
use App\Text\Editing\Position;
use App\Text\Recovery\Record;
use App\Text\Recovery\RecoverySource;
use App\Text\Saving\FileChange;
use App\Text\Saving\PairSource;
use App\Text\Saving\SaveOutcome;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\EditedPairs;

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->left = $this->files->write("a\nb\nc\n", 'left.txt');
    $this->right = $this->files->write("a\nB\nc\n", 'right.txt');

    // What was open when the app ended, with something typed before the second line of the left side.
    $this->before = new EditableComparison(new PairSource($this->left, $this->right)->read());
    $this->before->insert(Side::LEFT, Position::inLine(1), 'mine ');
    $this->recover = function (Side ...$sides): EditableComparison {
        $records = array_map(fn (Side $side) => in_array($side, $sides, true) ? Record::of($this->before, $side, 1) : null, Side::cases());
        $this->recovered = unserialize(serialize(new RecoverySource($this->left, $this->right, ...$records)))->read();

        return unserialize(serialize($this->recovered))->open();
    };
});

afterEach(function () {
    $this->files->remove();
});

it('shows the recovered text as unsaved edits over the file, and writes nothing', function () {
    $editing = ($this->recover)(Side::LEFT);

    expect($editing->comparison->left->toBytes())->toBe("a\nmine b\nc\n")
        ->and($editing->unsavedSides())->toBe([Side::LEFT])
        ->and($editing->editState(Side::LEFT, 0))->toBe(EditState::UNCHANGED)
        ->and($editing->editState(Side::LEFT, 1))->toBe(EditState::EDITED)
        ->and($editing->canUndo())->toBeFalse()
        ->and($editing->checkFile(Side::LEFT))->toBe(FileChange::NONE)
        ->and($this->recovered->notices)->toBe([])
        ->and($this->recovered->seconds)->toBeGreaterThan(0.0)
        ->and(file_get_contents($this->left))->toBe("a\nb\nc\n")
        ->and(EditedPairs::fault($editing))->toBeNull();

    expect($editing->save(Side::LEFT))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($this->left))->toBe("a\nmine b\nc\n")
        ->and($editing->unsavedSides())->toBe([]);
});

it('stays unsaved whatever is typed and undone after it', function () {
    $editing = ($this->recover)(Side::LEFT);
    $editing->insert(Side::LEFT, Position::inLine(0), 'x');
    $editing->undo();

    expect($editing->isModified(Side::LEFT))->toBeTrue();
});

it('brings both sides back', function () {
    $this->before->insert(Side::RIGHT, Position::inLine(2), 'yours ');
    $editing = ($this->recover)(Side::LEFT, Side::RIGHT);

    expect($editing->unsavedSides())->toBe(Side::cases())
        ->and($editing->comparison->right->toBytes())->toBe("a\nB\nyours c\n");
});

it('says that the file has changed since, and a save asks before it replaces it', function () {
    file_put_contents($this->left, "theirs\n");
    touch($this->left, time() + 50);
    $editing = ($this->recover)(Side::LEFT);

    expect($this->recovered->notices)->toHaveCount(1)
        ->and($this->recovered->notices[0])->toContain('left.txt')->toContain('changed on disk')
        ->and($editing->checkFile(Side::LEFT))->toBe(FileChange::CHANGED)
        ->and($editing->save(Side::LEFT))->toBe(SaveOutcome::CHANGED_ON_DISK)
        ->and(file_get_contents($this->left))->toBe("theirs\n")
        ->and($editing->comparison->left->toBytes())->toBe("a\nmine b\nc\n");
});

it('brings the text back when the file is gone, cannot be read or is no text of its encoding', function (Closure $spoil) {
    $spoil($this->left);
    $editing = ($this->recover)(Side::LEFT);

    expect($this->recovered->notices)->not->toBe([])
        ->and($editing->comparison->left->toBytes())->toBe("a\nmine b\nc\n")
        ->and($editing->isReadOnly(Side::LEFT))->toBeFalse()
        ->and($editing->isModified(Side::LEFT))->toBeTrue()
        ->and($editing->editState(Side::LEFT, 0))->toBe(EditState::EDITED);
})->with([
    'gone' => [fn (string $path) => unlink($path)],
    'a folder now' => [function (string $path): void {
        unlink($path);
        mkdir($path);
    }],
    'damaged' => [fn (string $path) => file_put_contents($path, "\xFF\xFEa\0\0\xD8\n\0")],
]);

it('has nothing unsaved when the file holds the text already, as after a save that was the last thing', function () {
    file_put_contents($this->left, "a\nmine b\nc\n");
    touch($this->left, time() + 50);
    $editing = ($this->recover)(Side::LEFT);

    expect($editing->unsavedSides())->toBe([])
        ->and($editing->checkFile(Side::LEFT))->toBe(FileChange::NONE)
        ->and($this->recovered->notices)->toBe([]);
});

it('takes the other side as it is on disk now', function () {
    file_put_contents($this->right, "a\nmine b\nc\n");
    $editing = ($this->recover)(Side::LEFT);

    expect($editing->comparison->result())->toBe(ComparisonResult::SAME);
});

it('brings the text back when the other file is not there', function () {
    unlink($this->right);
    $editing = ($this->recover)(Side::LEFT);

    expect($editing->comparison->left->toBytes())->toBe("a\nmine b\nc\n")
        ->and($editing->comparison->right->toBytes())->toBe('')
        ->and($editing->path(Side::RIGHT))->toBe($this->right)
        ->and($editing->isModified(Side::RIGHT))->toBeFalse()
        ->and($editing->isReadOnly(Side::RIGHT))->toBeFalse()
        ->and($this->recovered->notices[0])->toContain('right.txt');
});

it('lets nothing be written over another file that is there and cannot be read', function () {
    unlink($this->right);
    mkdir($this->right);
    $editing = ($this->recover)(Side::LEFT);

    expect($editing->isReadOnly(Side::RIGHT))->toBeTrue()
        ->and($editing->isReadOnly(Side::LEFT))->toBeFalse()
        ->and($this->recovered->notices[0])->toContain('is not a file');
});

it('brings back a new file that was never saved, and one that has no place', function (string $path) {
    $record = new Record(Side::LEFT, $path === '' ? '' : $this->files->at($path), $this->right, $this->before->comparison->left->encoding, false, null, null, 1, "new\n");
    $editing = new RecoverySource($record->path, $this->right, $record, null)->read()->open();

    expect($editing->isModified(Side::LEFT))->toBeTrue()
        ->and($editing->isReadOnly(Side::LEFT))->toBeFalse()
        ->and($editing->path(Side::LEFT))->toBe($record->path)
        ->and($editing->comparison->left->toBytes())->toBe("new\n");
})->with(['new.txt', '']);
