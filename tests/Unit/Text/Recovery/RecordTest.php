<?php

use App\Text\Document;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\Position;
use App\Text\Encoding;
use App\Text\LineEnding;
use App\Text\Recovery\Record;
use App\Text\Recovery\UnreadableRecord;
use App\Text\Saving\FileStamp;
use App\Text\Saving\PairSource;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->edited = function (string $bytes): EditableComparison {
        $editing = new EditableComparison(new PairSource($this->files->write($bytes, 'left.txt'), $this->files->write("x\n", 'right.txt'))->read());
        $editing->insert(Side::LEFT, Position::inLine(0), 'é');

        return $editing;
    };
});

afterEach(function () {
    $this->files->remove();
});

it('holds all that a save would need, and comes back as it was written', function () {
    $editing = ($this->edited)("\xEF\xBB\xBFa\r\nb");
    $record = Record::of($editing, Side::LEFT, 1_700_000_000);

    expect($record->side)->toBe(Side::LEFT)
        ->and($record->path)->toBe($this->files->at('left.txt'))
        ->and($record->otherPath)->toBe($this->files->at('right.txt'))
        ->and($record->encoding)->toBe(Encoding::UTF_8)
        ->and($record->hasByteOrderMark)->toBeTrue()
        ->and($record->ending)->toBe(LineEnding::WINDOWS)
        ->and($record->stamp)->toEqual(FileStamp::of($this->files->at('left.txt')))
        ->and($record->writtenAt)->toBe(1_700_000_000)
        ->and($record->text)->toBe("éa\r\nb")
        ->and(Record::fromBytes($record->toBytes()))->toEqual($record);
});

it('gives a document whose bytes are those the side would have been saved as', function (string $bytes) {
    $editing = ($this->edited)($bytes);
    $document = Record::fromBytes(Record::of($editing, Side::LEFT, 1)->toBytes())->document();

    expect($document->toBytes())->toBe($editing->comparison->left->toBytes())
        ->and($document->lines())->toEqual($editing->comparison->left->lines());
})->with([
    'UNIX' => "a\nb\n",
    'a mark and Windows endings' => "\xEF\xBB\xBFa\r\nb\r\n",
    'mixed endings' => "a\r\nb\nc\rd",
    'Windows-1252' => "caf\xE9\n",
    'UTF-16' => "\xFF\xFEa\0\n\0",
    'empty' => '',
]);

it('keeps characters that the encoding of the file cannot hold', function () {
    $editing = ($this->edited)("caf\xE9\n");
    $editing->insert(Side::LEFT, Position::inLine(0), '世');
    $record = Record::fromBytes(Record::of($editing, Side::LEFT, 1)->toBytes());

    expect($record->document()->line(0)->text)->toBe('世écafé')
        ->and($record->encoding)->toBe(Encoding::WINDOWS_1252);
});

it('keeps a path of any bytes, and a side with no file and no place', function () {
    $record = new Record(Side::RIGHT, '', "/tmp/a\nb\xE9 ü.txt", Encoding::UTF_8, false, null, null, 1, "line\n");

    expect(Record::fromBytes($record->toBytes()))->toEqual($record);
});

it('refuses bytes that are not a whole record', function (Closure $damage) {
    $bytes = Record::of(($this->edited)("a\nb\n"), Side::LEFT, 1)->toBytes();

    expect(fn () => Record::fromBytes($damage($bytes)))->toThrow(UnreadableRecord::class);
})->with([
    'nothing' => [fn (string $bytes) => ''],
    'cut short' => [fn (string $bytes) => substr($bytes, 0, -1)],
    'only the beginning' => [fn (string $bytes) => substr($bytes, 0, 30)],
    'another character in the text' => [fn (string $bytes) => substr($bytes, 0, -2).'c'."\n"],
    'another character in the path' => [fn (string $bytes) => str_replace('left.txt', 'lefT.txt', $bytes)],
    'something else' => [fn (string $bytes) => "hello\nworld\n"],
]);

it('makes a document of text without reading a file', function () {
    $document = Document::ofText("a\nb", Encoding::UTF_16LE, true);

    expect($document->toBytes())->toBe("\xFF\xFEa\0\n\0b\0")
        ->and($document->isReadOnly())->toBeFalse();
});
