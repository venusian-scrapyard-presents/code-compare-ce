<?php

use App\Text\Editing\EditableComparison;
use App\Text\Editing\EditState;
use App\Text\Editing\FinishedReload;
use App\Text\Editing\PendingReload;
use App\Text\Editing\Position;
use App\Text\Encoding;
use App\Text\ReadFailed;
use App\Text\Saving\FileChange;
use App\Text\Saving\PairSource;
use App\Text\Saving\SaveOutcome;
use App\Text\Settings;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\EditedPairs;

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->left = $this->files->write("a();\nb();\nc();\n", 'left.txt');
    $this->right = $this->files->write("a();\nb();\nc();\n", 'right.txt');
    $this->editing = new EditableComparison(new PairSource($this->left, $this->right, new Settings(orphansAlwaysImportant: true))->read());
});

afterEach(function () {
    $this->files->remove();
});

/**
 * Do the work in a worker, as far as the data goes.
 */
function readElsewhere(PendingReload $pending): FinishedReload
{
    return unserialize(serialize(unserialize(serialize($pending))->read()));
}

it('takes one side from disk and leaves the other as it is, unsaved text included', function (Side $side) {
    $editing = $this->editing;
    $other = $side->other();
    $path = $editing->path($side);

    $editing->insert($other, Position::inLine(0), '1');
    $editing->save($other);
    $editing->insert($other, Position::inLine(1), '2');
    $editing->allowEditing($other, false);
    $editing->insert($side, Position::inLine(2), 'lost');
    $kept = $editing->comparison->document($other);
    $bytes = $kept->toBytes();
    file_put_contents($path, "new();\na();\nb();\nc();\n");

    expect($editing->checkFile($side))->toBe(FileChange::CHANGED)
        ->and($editing->applyReload(readElsewhere($editing->sideReload($side))))->toBeTrue()
        ->and($editing->comparison->document($side)->toBytes())->toBe("new();\na();\nb();\nc();\n")
        ->and($editing->checkFile($side))->toBe(FileChange::NONE)
        ->and($editing->isModified($side))->toBeFalse()
        ->and(EditedPairs::snapshot($editing)['states'][$side === Side::LEFT ? 0 : 1])->toBe(array_fill(0, 5, 'UNCHANGED'))
        ->and($editing->isReadOnly($side))->toBeFalse()
        ->and($editing->comparison->document($other))->toBe($kept)
        ->and($kept->toBytes())->toBe($bytes)
        ->and($editing->isModified($other))->toBeTrue()
        ->and($editing->editState($other, 0))->toBe(EditState::SAVED)
        ->and($editing->editState($other, 1))->toBe(EditState::EDITED)
        ->and($editing->isReadOnly($other))->toBeTrue()
        ->and($editing->canUndo())->toBeFalse()
        ->and($editing->canRedo())->toBeFalse()
        ->and($editing->comparison->settings->orphansAlwaysImportant)->toBeTrue()
        ->and(EditedPairs::fault($editing))->toBeNull();
})->with(Side::cases());

it('aligns the pair anew, and both sides can be edited and saved on', function () {
    $this->editing->deleteLine(Side::RIGHT, Position::inLine(1));
    file_put_contents($this->left, "c();\nd();\n");
    $this->editing->applyReload($this->editing->sideReload(Side::LEFT)->read());

    expect(EditedPairs::rows($this->editing))->toBe(['~|a();', 'c();|c();', 'd();|~', '|']);

    $this->editing->copy(Side::LEFT, [0, 1, 2, 3]);
    $this->editing->undo();
    $this->editing->redo();

    expect($this->editing->save(Side::RIGHT))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($this->right))->toBe("c();\nd();\n")
        ->and($this->editing->unsavedSides())->toBe([]);
});

it('reads a side in the encoding chosen for it, and keeps the one chosen for the other', function () {
    $editing = new EditableComparison(new PairSource($this->left, $this->right, leftEncoding: Encoding::ISO_8859_1, rightEncoding: Encoding::ISO_8859_15)->read());
    file_put_contents($this->left, "caf\xC3\xA9\n");
    $editing->applyReload(readElsewhere($editing->sideReload(Side::LEFT)));

    expect($editing->comparison->left->encoding)->toBe(Encoding::ISO_8859_1)
        ->and($editing->comparison->left->line(0)->text)->toBe('cafÃ©')
        ->and($editing->source()->leftEncoding)->toBe(Encoding::ISO_8859_1)
        ->and($editing->source()->rightEncoding)->toBe(Encoding::ISO_8859_15);
});

it('finds the encoding anew when none was chosen', function () {
    file_put_contents($this->left, "caf\xE9 au lait\n");
    $this->editing->applyReload($this->editing->sideReload(Side::LEFT)->read());

    expect($this->editing->comparison->left->encoding)->toBe(Encoding::WINDOWS_1252)
        ->and($this->editing->source()->leftEncoding)->toBeNull();
});

it('refuses a side read before text or rows changed', function (Closure $meanwhile) {
    file_put_contents($this->left, "new();\n");
    $finished = $this->editing->sideReload(Side::LEFT)->read();
    $meanwhile($this->editing);
    $before = EditedPairs::snapshot($this->editing);
    $canUndo = $this->editing->canUndo();

    expect($this->editing->applyReload($finished))->toBeFalse()
        ->and(EditedPairs::snapshot($this->editing))->toBe($before)
        ->and($this->editing->canUndo())->toBe($canUndo);
})->with([
    'the side itself edited' => [fn (EditableComparison $editing) => $editing->insert(Side::LEFT, Position::inLine(0), 'x')],
    'the other side edited' => [fn (EditableComparison $editing) => $editing->insert(Side::RIGHT, Position::inLine(0), 'x')],
    'recompared' => [fn (EditableComparison $editing) => $editing->apply($editing->recomparison()->find())],
    'reloaded already' => [fn (EditableComparison $editing) => $editing->applyReload($editing->sideReload(Side::LEFT)->read())],
]);

it('refuses a side read before that side was saved, and not one read before the other was', function () {
    $this->editing->insert(Side::LEFT, Position::inLine(0), 'x');
    $this->editing->insert(Side::RIGHT, Position::inLine(0), 'y');
    $finished = $this->editing->sideReload(Side::LEFT)->read();
    $this->editing->saveAs(Side::LEFT, $this->files->at('other.txt'));

    expect($this->editing->applyReload($finished))->toBeFalse()
        ->and($this->editing->path(Side::LEFT))->toEndWith('other.txt')
        ->and($this->editing->comparison->left->line(0)->text)->toBe('xa();');

    $finished = $this->editing->sideReload(Side::LEFT)->read();
    $this->editing->save(Side::RIGHT);

    expect($this->editing->applyReload($finished))->toBeTrue();
});

it('leaves everything as it was when the file cannot be read', function () {
    $this->editing->insert(Side::RIGHT, Position::inLine(0), 'x');
    $before = EditedPairs::snapshot($this->editing);
    unlink($this->left);

    expect(fn () => $this->editing->sideReload(Side::LEFT)->read())->toThrow(ReadFailed::class)
        ->and(EditedPairs::snapshot($this->editing))->toBe($before)
        ->and($this->editing->canUndo())->toBeTrue()
        ->and($this->editing->isModified(Side::RIGHT))->toBeTrue();
});

it('reads a side in another encoding than it was read in, and stays with that one', function () {
    $path = $this->files->write("caf\xE9 \xCD\xC9\xD2\n", 'left.txt');
    $editing = new EditableComparison(new PairSource($path, $this->right)->read());

    $editing->applyReload($editing->sideReload(Side::LEFT, $editing->file(Side::LEFT)->readAs(Encoding::KOI8_R))->read());
    expect($editing->file(Side::LEFT)->chosen)->toBe(Encoding::KOI8_R)
        ->and($editing->comparison->document(Side::LEFT)->encoding)->toBe(Encoding::KOI8_R)
        ->and($editing->comparison->document(Side::LEFT)->line(0)->text)->toEndWith('мир')
        ->and($editing->file(Side::RIGHT)->chosen)->toBeNull();

    $editing->applyReload($editing->sideReload(Side::LEFT)->read());
    expect($editing->comparison->document(Side::LEFT)->encoding)->toBe(Encoding::KOI8_R);
});
