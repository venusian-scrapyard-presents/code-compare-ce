<?php

use App\Text\Encoding;
use App\Text\Recovery\LostComparison;
use App\Text\Recovery\Record;
use App\Text\Recovery\RecordNotWritten;
use App\Text\Recovery\RecordStore;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;

/*
 * Two stores on one folder are two runs of the app: the one that wrote the records, and a later one. A
 * run that has ended, however it did, no longer holds the lock on its records.
 */

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->folder = $this->files->at('recovery');
    $this->store = new RecordStore($this->folder);
    $this->next = new RecordStore($this->folder);
    $this->record = fn (string $text = "text\n", Side $side = Side::LEFT, int $writtenAt = 1): Record => new Record($side, "/work/{$side->name}.txt", '/work/other.txt', Encoding::UTF_8, false, null, null, $writtenAt, $text);
    $this->crash = function (): void {
        $this->store = null;
    };
    $this->texts = fn (array $lost): array => array_map(fn (LostComparison $one) => array_map(fn (Side $side) => $one->record($side)?->text, Side::cases()), $lost);
    $this->names = fn (): array => array_values(array_filter(
        array_map(fn (SplFileInfo $file) => $file->getFilename(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->folder, FilesystemIterator::SKIP_DOTS)), false)),
        fn (string $name) => ! str_ends_with($name, 'lock'),
    ));
});

afterEach(function () {
    $this->store = $this->next = null;
    $this->files->remove();
});

it('finds nothing at first, and makes nothing by looking', function () {
    expect($this->store->abandoned()->comparisons)->toBe([])
        ->and($this->store->abandoned()->damaged)->toBe([])
        ->and(file_exists($this->folder))->toBeFalse();
});

it('gives what a run left behind, both sides of a comparison together', function () {
    $this->store->write(1, ($this->record)('left'));
    $this->store->write(1, ($this->record)('right', Side::RIGHT));
    $this->store->write(2, ($this->record)('other', Side::RIGHT));
    ($this->crash)();

    $lost = $this->next->abandoned()->comparisons;
    expect(($this->texts)($lost))->toBe([['left', 'right'], [null, 'other']])
        ->and($lost[0]->path(Side::LEFT))->toBe('/work/LEFT.txt')
        ->and($lost[0]->path(Side::RIGHT))->toBe('/work/RIGHT.txt')
        ->and($lost[1]->path(Side::LEFT))->toBe('/work/other.txt')
        ->and($lost[0]->key())->not->toBe($lost[1]->key());
});

it('leaves alone what another run that goes on has written', function () {
    $this->store->write(1, ($this->record)());
    expect($this->next->abandoned()->comparisons)->toBe([]);

    // And what a run has found is not given to a third as well.
    ($this->crash)();
    $this->next->abandoned();
    expect(new RecordStore($this->folder)->abandoned()->comparisons)->toBe([]);
});

it('keeps one record for a side, the last one written, and only for the user to read', function () {
    $this->store->write(1, ($this->record)('one'));
    $file = $this->store->write(1, ($this->record)('two'));

    expect(($this->names)())->toBe([basename($file)])
        ->and(fileperms($file) & 0777)->toBe(0600)
        ->and(fileperms(dirname($file)) & 0777)->toBe(0700);

    ($this->crash)();
    expect(($this->texts)($this->next->abandoned()->comparisons))->toBe([['two', null]]);
});

it('forgets a record that is removed, and leaves nothing of a run that ended with none', function () {
    $file = $this->store->write(1, ($this->record)());
    $this->store->remove($file);
    $this->store->remove($file);
    expect(($this->names)())->toBe([]);

    $this->store->close();
    expect(glob("{$this->folder}/*"))->toBe([]);
});

it('writes again after it was closed or its folder was taken away', function () {
    $file = $this->store->write(1, ($this->record)());
    unlink($file);
    array_map(unlink(...), glob(dirname($file).'/{,.}lock', GLOB_BRACE));
    rmdir(dirname($file));

    expect(file_exists($this->store->write(1, ($this->record)())))->toBeTrue();
});

it('gives the records again to the next run when they were neither opened nor discarded', function () {
    $this->store->write(1, ($this->record)());
    ($this->crash)();
    $this->next->abandoned();
    $this->next->close();

    expect(new RecordStore($this->folder)->abandoned()->comparisons)->toHaveCount(1);
});

it('takes a record over as its own, under another number', function () {
    $this->store->write(1, ($this->record)());
    ($this->crash)();
    $lost = $this->next->abandoned()->comparisons[0];
    $old = $lost->files[Side::LEFT->name];
    $new = $this->next->adopt($old, 7, Side::LEFT);

    expect(file_exists($old))->toBeFalse()
        ->and(file_exists($new))->toBeTrue()
        ->and($new)->toBe($this->next->write(7, ($this->record)()));
});

it('puts a record that cannot be read aside, says where, and loses none of its bytes', function () {
    $file = $this->store->write(1, ($this->record)());
    $this->store->write(2, ($this->record)('good'));
    file_put_contents($file, 'half a rec');
    ($this->crash)();

    $found = $this->next->abandoned();
    expect(($this->texts)($found->comparisons))->toBe([['good', null]])
        ->and($found->damaged)->toHaveCount(1)
        ->and(file_get_contents($found->damaged[0]))->toBe('half a rec')
        ->and(dirname($found->damaged[0]))->toBe("{$this->folder}/aside");

    // It is told of once, and stays where it was put.
    $this->next = null;
    expect(new RecordStore($this->folder)->abandoned()->damaged)->toBe([])
        ->and(file_exists($found->damaged[0]))->toBeTrue();
});

it('goes by the last whole record when the run ended while it was writing', function () {
    $file = $this->store->write(1, ($this->record)('before'));
    file_put_contents("{$file}.part", substr(($this->record)('after')->toBytes(), 0, -2));
    $other = $this->store->write(2, ($this->record)('before'));
    file_put_contents("{$other}.part", ($this->record)('after')->toBytes());
    $first = $this->store->write(3, ($this->record)('first'));
    rename($first, "{$first}.part");
    ($this->crash)();

    $found = $this->next->abandoned();
    expect(($this->texts)($found->comparisons))->toBe([['before', null], ['after', null], ['first', null]])
        ->and($found->damaged)->toBe([]);
});

it('puts the beginning of a first record aside, since there is no other', function () {
    $file = $this->store->write(1, ($this->record)());
    unlink($file);
    file_put_contents("{$file}.part", 'codecompare');
    ($this->crash)();
    $found = $this->next->abandoned();

    expect($found->comparisons)->toBe([])
        ->and(file_get_contents($found->damaged[0]))->toBe('codecompare');
});

it('says so when a record cannot be written', function () {
    $this->files->write('a file where the folder should be', 'recovery');

    expect(fn () => $this->store->write(1, ($this->record)()))->toThrow(RecordNotWritten::class);
});

it('leaves nothing half written when a record cannot take its place', function () {
    $file = $this->store->write(1, ($this->record)());
    unlink($file);
    mkdir("{$file}/in-the-way", recursive: true);

    expect(fn () => $this->store->write(1, ($this->record)()))->toThrow(RecordNotWritten::class)
        ->and(file_exists("{$file}.part"))->toBeFalse();
});

it('leaves a record where it is when it cannot be taken over', function () {
    $blocked = new RecordStore($this->files->write('a file', 'in-the-way'));
    $file = $this->files->write('a record', 'left.unsaved');

    expect($blocked->adopt($file, 1, Side::LEFT))->toBe($file)
        ->and(file_get_contents($file))->toBe('a record')
        ->and($this->store->adopt($this->files->at('nowhere'), 1, Side::LEFT))->toBe($this->files->at('nowhere'));
});
