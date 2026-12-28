<?php

use App\Text\ComparisonResult;
use App\Text\Editing\EditableComparison;
use App\Text\Encoding;
use App\Text\Saving\OpenedPair;
use App\Text\Saving\PairSource;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;
});

afterEach(function () {
    $this->files->remove();
});

it('opens a pair as its source reads it', function () {
    $source = new PairSource($this->files->write("a\nb", 'left'), $this->files->write("a\nc", 'right'), state: 3, saves: 2);
    $opened = OpenedPair::read($source);

    expect($opened->pair)->toEqual($source->read())
        ->and($opened->pair->state)->toBe(3)
        ->and($opened->error(Side::LEFT))->toBeNull()
        ->and($opened->seconds)->toBeGreaterThan(0.0)
        ->and(unserialize(serialize($opened)))->toEqual($opened);
});

it('compares a file with nothing on the other side as an empty text', function () {
    $opened = OpenedPair::read(new PairSource($this->files->write("one\ntwo\n", 'left'), ''));
    $editing = new EditableComparison($opened->pair);

    expect($editing->comparison->result())->toBe(ComparisonResult::IMPORTANT_DIFFERENCES)
        ->and($editing->comparison->row(0)->right)->toBeNull()
        ->and($editing->isReadOnly(Side::RIGHT))->toBeFalse()
        ->and($editing->isModified(Side::RIGHT))->toBeFalse()
        ->and($editing->isReadOnly(Side::LEFT))->toBeFalse();
});

it('says for each side why it could not be read', function () {
    $opened = OpenedPair::read(new PairSource($this->files->at('missing'), $this->files->at('')));

    expect($opened->pair)->toBeNull()
        ->and($opened->error(Side::LEFT))->toContain('missing')->toContain('does not exist')
        ->and($opened->error(Side::RIGHT))->toContain('is not a file');
});

it('reads a side in the encoding that was chosen for it', function () {
    $path = $this->files->write("\xE9", 'left');
    $opened = OpenedPair::read(new PairSource($path, $path, leftEncoding: Encoding::WINDOWS_1252));

    expect($opened->pair->comparison->left->line(0)->text)->toBe('é')
        ->and($opened->pair->left->chosen)->toBe(Encoding::WINDOWS_1252);
});
