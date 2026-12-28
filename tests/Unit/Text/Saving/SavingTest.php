<?php

use App\Text\Editing\EditableComparison;
use App\Text\Editing\EditState;
use App\Text\Editing\Position;
use App\Text\Encoding;
use App\Text\ReadOnlyDocument;
use App\Text\Saving\FileChange;
use App\Text\Saving\PairSource;
use App\Text\Saving\SaveFailed;
use App\Text\Saving\SaveOutcome;
use App\Text\Saving\TextFile;
use App\Text\Saving\TextPair;
use App\Text\Side;
use App\Text\UnwritableText;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->open = fn (string $left, string $right = "x\n", string $name = 'left.txt') => new EditableComparison(new PairSource(
        $this->files->write($left, $name),
        $this->files->write($right, 'right.txt'),
    )->read());
});

afterEach(function () {
    $this->files->remove();
});

/**
 * Write a file the way another program would, at a later time.
 */
function writtenByAnother(string $path, string $bytes): void
{
    file_put_contents($path, $bytes);
    touch($path, time() + 10);
}

it('writes a side back in its encoding, with its mark, its endings and its permissions', function (string $bytes, string $after) {
    $editing = ($this->open)($bytes);
    chmod($editing->path(Side::LEFT), 0750);
    $editing->insert(Side::LEFT, Position::inLine(1, 0), 'é');

    expect($editing->save(Side::LEFT))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($editing->path(Side::LEFT)))->toBe($after)
        ->and(fileperms($editing->path(Side::LEFT)) & 0777)->toBe(0750)
        ->and(file_get_contents($editing->path(Side::RIGHT)))->toBe("x\n");
})->with([
    'UTF-8 with a mark, Windows endings' => ["\xEF\xBB\xBFa\r\nb\r\n", "\xEF\xBB\xBFa\r\n\xC3\xA9b\r\n"],
    'Windows-1252, no final newline' => ["caf\xE9\nb", "caf\xE9\n\xE9b"],
    'UTF-16 with a mark' => ["\xFF\xFEa\0\n\0b\0", "\xFF\xFEa\0\n\0\xE9\0b\0"],
    'mixed endings' => ["a\r\nb\nc\r", "a\r\n\xC3\xA9b\nc\r"],
]);

it('saves a merge: copied, typed, undone and saved again', function () {
    $editing = ($this->open)("a();\nb();\nc();\n", "a();\nc();\nd();\n");
    $editing->copy(Side::LEFT, array_keys($editing->comparison->rows()));
    $editing->insert(Side::RIGHT, Position::inLine(0), '// ');
    $editing->save(Side::RIGHT);

    expect(file_get_contents($editing->path(Side::RIGHT)))->toBe("// a();\nb();\nc();\n");

    $editing->undo();

    expect($editing->save(Side::RIGHT))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($editing->path(Side::RIGHT)))->toBe("a();\nb();\nc();\n")
        ->and($editing->unsavedSides())->toBe([]);
});

it('does not write a side that is not modified', function () {
    $editing = ($this->open)("a\n");
    touch($editing->path(Side::LEFT), 1_000_000_000);
    $editing = new EditableComparison($editing->source()->read());

    expect($editing->save(Side::LEFT))->toBe(SaveOutcome::NOT_MODIFIED)
        ->and($editing->checkFile(Side::LEFT))->toBe(FileChange::NONE);
});

it('follows a symbolic link', function () {
    $target = $this->files->write("a\n", 'target.txt');
    $link = $this->files->link('link.txt', 'target.txt');
    $editing = new EditableComparison(new PairSource($link, $target)->read());
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');
    $editing->save(Side::LEFT);

    expect(is_link($link))->toBeTrue()
        ->and(file_get_contents($target))->toBe("za\n")
        ->and($editing->checkFile(Side::LEFT))->toBe(FileChange::NONE)
        ->and($editing->checkFile(Side::RIGHT))->toBe(FileChange::CHANGED);
});

// A file changed on disk

it('does not save over a file that changed since it was read, until told to', function () {
    $editing = ($this->open)("a\n");
    $path = $editing->path(Side::LEFT);
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');
    writtenByAnother($path, "other\n");

    expect($editing->checkFile(Side::LEFT))->toBe(FileChange::CHANGED)
        ->and($editing->checkFile(Side::RIGHT))->toBe(FileChange::NONE)
        ->and($editing->save(Side::LEFT))->toBe(SaveOutcome::CHANGED_ON_DISK)
        ->and(file_get_contents($path))->toBe("other\n")
        ->and($editing->isModified(Side::LEFT))->toBeTrue()
        ->and($editing->save(Side::LEFT, [SaveOutcome::WRITE_PROTECTED]))->toBe(SaveOutcome::CHANGED_ON_DISK)
        ->and($editing->save(Side::LEFT, [SaveOutcome::CHANGED_ON_DISK]))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($path))->toBe("za\n")
        ->and($editing->checkFile(Side::LEFT))->toBe(FileChange::NONE);
});

it('does not take its own save for a change by another', function () {
    $editing = ($this->open)("a\n");
    $at = Position::inLine(0);

    foreach (['1', '2'] as $character) {
        $at = $editing->insert(Side::LEFT, $at, $character);

        expect($editing->save(Side::LEFT))->toBe(SaveOutcome::SAVED);
    }

    expect($editing->checkFile(Side::LEFT))->toBe(FileChange::NONE);
});

it('has text to save when its file is gone, and makes it again', function () {
    $editing = ($this->open)("a\n");
    $path = $editing->path(Side::LEFT);
    unlink($path);

    expect($editing->checkFile(Side::LEFT))->toBe(FileChange::GONE)
        ->and($editing->isModified(Side::LEFT))->toBeTrue()
        ->and($editing->save(Side::LEFT))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($path))->toBe("a\n")
        ->and($editing->isModified(Side::LEFT))->toBeFalse();
});

// What cannot be saved

it('asks before it writes over a write-protected file', function () {
    $editing = ($this->open)("a\n");
    $path = $editing->path(Side::LEFT);
    chmod($path, 0444);
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');

    expect($editing->save(Side::LEFT))->toBe(SaveOutcome::WRITE_PROTECTED)
        ->and(file_get_contents($path))->toBe("a\n")
        ->and($editing->save(Side::LEFT, [SaveOutcome::WRITE_PROTECTED]))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($path))->toBe("za\n");
});

it('says when the path cannot be written, and keeps the text as modified', function () {
    $this->files->folder('folder');
    $editing = ($this->open)("a\n", name: 'folder/left.txt');
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');
    unlink($editing->path(Side::LEFT));
    rmdir($this->files->at('folder'));

    expect(fn () => $editing->save(Side::LEFT))->toThrow(SaveFailed::class)
        ->and($editing->isModified(Side::LEFT))->toBeTrue()
        ->and($editing->editState(Side::LEFT, 0))->toBe(EditState::EDITED)
        ->and($editing->saveAs(Side::LEFT, $this->files->at('elsewhere.txt')))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($this->files->at('elsewhere.txt')))->toBe("za\n");
});

it('reports the characters the encoding cannot hold and saves in another one', function () {
    $editing = ($this->open)("caf\xE9\n");
    $path = $editing->path(Side::LEFT);
    $editing->insert(Side::LEFT, Position::inLine(0), 'Ж');
    $refusal = null;

    try {
        $editing->save(Side::LEFT);
    } catch (UnwritableText $exception) {
        $refusal = $exception;
    }

    expect($refusal?->encoding)->toBe(Encoding::WINDOWS_1252)
        ->and($refusal->characters[0]->character)->toBe('Ж')
        ->and(file_get_contents($path))->toBe("caf\xE9\n")
        ->and($editing->isModified(Side::LEFT))->toBeTrue()
        ->and($editing->save(Side::LEFT, encoding: Encoding::UTF_8))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($path))->toBe("Жcafé\n")
        ->and($editing->comparison->left->encoding)->toBe(Encoding::UTF_8)
        ->and($editing->source()->leftEncoding)->toBe(Encoding::UTF_8);
});

it('keeps its encoding when saving in another one fails', function () {
    $editing = ($this->open)("caf\xE9\n");

    expect(fn () => $editing->saveAs(Side::LEFT, $this->files->at('gone/file.txt'), encoding: Encoding::UTF_8))->toThrow(SaveFailed::class)
        ->and($editing->comparison->left->encoding)->toBe(Encoding::WINDOWS_1252)
        ->and($editing->path(Side::LEFT))->toEndWith('left.txt');
});

it('does not save a side with bytes that could not be read', function () {
    $editing = ($this->open)("\xE9\nb");
    $path = $editing->path(Side::LEFT);

    expect($editing->isReadOnly(Side::LEFT))->toBeTrue()
        ->and($editing->save(Side::LEFT))->toBe(SaveOutcome::NOT_MODIFIED)
        ->and(fn () => $editing->save(Side::LEFT, encoding: Encoding::UTF_16LE))->toThrow(ReadOnlyDocument::class)
        ->and(fn () => $editing->saveAs(Side::LEFT, $this->files->at('copy.txt')))->toThrow(ReadOnlyDocument::class)
        ->and(file_exists($this->files->at('copy.txt')))->toBeFalse()
        ->and(file_get_contents($path))->toBe("\xE9\nb");
});

it('cannot edit a side where nothing can be saved', function () {
    $pair = new PairSource($this->files->write("a\n", 'left.txt'), $this->files->write("b\n", 'right.txt'))->read();
    $gone = new TextFile($this->files->at('gone/file.txt'), null);
    $editing = new EditableComparison(new TextPair($pair->comparison, $gone, $pair->right));

    expect($editing->isReadOnly(Side::LEFT))->toBeTrue()
        ->and($editing->whyReadOnly(Side::LEFT))->toContain('gone/file.txt')
        ->and(fn () => $editing->copy(Side::RIGHT, [0]))->toThrow(ReadOnlyDocument::class)
        ->and($editing->isReadOnly(Side::RIGHT))->toBeFalse();
});

// Under another name

it('saves under another path, which is its path from then on', function () {
    $editing = ($this->open)("a\n");
    $old = $editing->path(Side::LEFT);
    $new = $this->files->write('something else', 'new.txt');
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');

    expect($editing->saveAs(Side::LEFT, $new))->toBe(SaveOutcome::SAVED)
        ->and($editing->path(Side::LEFT))->toBe($new)
        ->and(file_get_contents($new))->toBe("za\n")
        ->and(file_get_contents($old))->toBe("a\n")
        ->and($editing->isModified(Side::LEFT))->toBeFalse()
        ->and($editing->source()->left)->toBe($new);

    $editing->insert(Side::LEFT, Position::inLine(0), 'y');
    $editing->save(Side::LEFT);

    expect(file_get_contents($new))->toBe("yza\n")
        ->and(file_get_contents($old))->toBe("a\n");
});

it('asks about a change on disk when it is saved under its own name again', function () {
    $editing = ($this->open)("a\n");
    writtenByAnother($editing->path(Side::LEFT), "other\n");

    expect($editing->saveAs(Side::LEFT, $editing->path(Side::LEFT)))->toBe(SaveOutcome::CHANGED_ON_DISK);
});
