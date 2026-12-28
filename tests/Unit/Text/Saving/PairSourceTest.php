<?php

use App\Text\Comparison;
use App\Text\Document;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\Position;
use App\Text\Encoding;
use App\Text\ReadFailed;
use App\Text\Saving\FileChange;
use App\Text\Saving\PairSource;
use App\Text\Saving\TextFile;
use App\Text\Saving\TextPair;
use App\Text\Settings;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;
use Tests\Fixtures\EditedPairs;

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->left = $this->files->write("a();\nb();\n", 'left.txt');
    $this->right = $this->files->write("a();\nc();\n", 'right.txt');
});

afterEach(function () {
    $this->files->remove();
});

it('reads and compares two files, here or in a worker', function () {
    $source = new PairSource($this->left, $this->right, new Settings(compareLineEndings: true), rightEncoding: Encoding::ISO_8859_1);
    $editing = new EditableComparison(unserialize(serialize(unserialize(serialize($source))->read())));
    $editing->copySection(Side::LEFT, 1);

    expect(EditedPairs::rows($editing))->toBe(['a();|a();', 'b();|b();', '|'])
        ->and($editing->comparison->settings->compareLineEndings)->toBeTrue()
        ->and($editing->comparison->right->encoding)->toBe(Encoding::ISO_8859_1)
        ->and($editing->checkFile(Side::RIGHT))->toBe(FileChange::NONE)
        ->and($editing->path(Side::LEFT))->toBe($this->left);
});

it('reads both files again, and drops edits and history', function () {
    $editing = new EditableComparison(new PairSource($this->left, $this->right, new Settings(orphansAlwaysImportant: true))->read());
    $editing->allowEditing(Side::RIGHT, false);
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');
    file_put_contents($this->right, "a();\nb();\nmore();\n");

    expect($editing->reload($editing->source()->read()))->toBeTrue()
        ->and(EditedPairs::rows($editing))->toBe(['a();|a();', 'b();|b();', '~|more();', '|'])
        ->and($editing->canUndo())->toBeFalse()
        ->and($editing->unsavedSides())->toBe([])
        ->and($editing->comparison->settings->orphansAlwaysImportant)->toBeTrue()
        ->and($editing->isReadOnly(Side::RIGHT))->toBeTrue()
        ->and($editing->checkFile(Side::RIGHT))->toBe(FileChange::NONE);
});

it('refuses files read before the text was edited', function () {
    $editing = new EditableComparison(new PairSource($this->left, $this->right)->read());
    $pair = $editing->source()->read();
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');

    expect($editing->reload($pair))->toBeFalse()
        ->and($editing->comparison->left->line(0)->text)->toBe('za();');
});

it('refuses files read before a side was saved', function () {
    $editing = new EditableComparison(new PairSource($this->left, $this->right)->read());
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');
    $pair = $editing->source()->read();
    $editing->save(Side::LEFT);

    expect($editing->reload($pair))->toBeFalse()
        ->and($editing->comparison->left->line(0)->text)->toBe('za();')
        ->and($editing->checkFile(Side::LEFT))->toBe(FileChange::NONE)
        ->and($editing->reload($editing->source()->read()))->toBeTrue();
});

it('leaves what is open alone when a file cannot be read again', function () {
    $editing = new EditableComparison(new PairSource($this->left, $this->right)->read());
    $editing->insert(Side::LEFT, Position::inLine(0), 'z');
    unlink($this->right);

    expect(fn () => $editing->source()->read())->toThrow(ReadFailed::class)
        ->and($editing->comparison->left->line(0)->text)->toBe('za();')
        ->and($editing->canUndo())->toBeTrue();
});

it('is not edited before the comparison has finished', function () {
    $comparison = new Comparison(Document::fromBytes('a'), Document::fromBytes('b'));
    $file = new TextFile($this->left, null);

    expect(fn () => new EditableComparison(new TextPair($comparison, $file, $file)))->toThrow(InvalidArgumentException::class);
});
