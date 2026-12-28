<?php

use App\Text\Document;
use App\Text\Encoding;
use App\Text\Line;
use App\Text\LineEnding;
use App\Text\ReadFailed;
use App\Text\ReadOnlyDocument;
use App\Text\UnwritableText;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;
});

afterEach(function () {
    $this->files->remove();
});

/**
 * The lines of a document as pairs of text and ending.
 *
 * @return list<array{string, LineEnding}>
 */
function textsAndEndings(Document $document): array
{
    return array_map(fn (Line $line) => [$line->text, $line->ending], $document->lines());
}

/**
 * @return list<string>
 */
function textsOf(Document $document): array
{
    return array_column($document->lines(), 'text');
}

// Splitting

it('splits by the table of endings', function (string $bytes, array $lines) {
    expect(textsAndEndings(Document::fromBytes($bytes)))->toBe($lines);
})->with([
    'CR LF' => ["a\r\nb", [['a', LineEnding::WINDOWS], ['b', LineEnding::NONE]]],
    'LF' => ["a\nb", [['a', LineEnding::UNIX], ['b', LineEnding::NONE]]],
    'CR' => ["a\rb", [['a', LineEnding::MACINTOSH], ['b', LineEnding::NONE]]],
    'CR CR LF, one damaged ending' => ["a\r\r\nb", [['a', LineEnding::DAMAGED_WINDOWS], ['b', LineEnding::NONE]]],
    'CR CR, two endings' => ["a\r\rb", [['a', LineEnding::MACINTOSH], ['', LineEnding::MACINTOSH], ['b', LineEnding::NONE]]],
    'CR CR CR LF, the last three being the damaged ending' => ["a\r\r\r\nb", [['a', LineEnding::MACINTOSH], ['', LineEnding::DAMAGED_WINDOWS], ['b', LineEnding::NONE]]],
    'LF CR, two endings' => ["a\n\rb", [['a', LineEnding::UNIX], ['', LineEnding::MACINTOSH], ['b', LineEnding::NONE]]],
    'the end of the file' => ['a', [['a', LineEnding::NONE]]],
    'an ending at the end, with one more line after it' => ["a\n", [['a', LineEnding::UNIX], ['', LineEnding::NONE]]],
    'a CR at the end' => ["a\r", [['a', LineEnding::MACINTOSH], ['', LineEnding::NONE]]],
    'an empty file' => ['', [['', LineEnding::NONE]]],
    'only an ending' => ["\n", [['', LineEnding::UNIX], ['', LineEnding::NONE]]],
    'characters that other programs break lines at' => ["a\x0B\x0C\u{85}\u{2028}b", [["a\x0B\x0C\u{85}\u{2028}b", LineEnding::NONE]]],
]);

it('knows the ending style of a file, and whether it is mixed', function (string $bytes, ?LineEnding $style, bool $mixed) {
    $document = Document::fromBytes($bytes);

    expect($document->endingStyle())->toBe($style)
        ->and($document->isMixed())->toBe($mixed);
})->with([
    'one style' => ["a\r\nb\r\n", LineEnding::WINDOWS, false],
    'the first ending names a mixed file' => ["a\nb\r\nc\r\n", LineEnding::UNIX, true],
    'a damaged ending is of the Windows style' => ["a\r\r\nb\r\n", LineEnding::WINDOWS, false],
    'no ending' => ['a', null, false],
]);

it('does not break a long line', function () {
    $document = Document::fromBytes(str_repeat('x', 200_000)."\nb");

    expect($document)->toHaveCount(2)
        ->and(strlen($document->line(0)->text))->toBe(200_000);
});

// Decoding

it('decodes to UTF-8 and leaves the mark out of line 1', function (string $bytes, Encoding $encoding, bool $mark) {
    $document = Document::fromBytes($bytes);

    expect($document->encoding)->toBe($encoding)
        ->and($document->hasByteOrderMark)->toBe($mark)
        ->and($document->isReadOnly())->toBeFalse()
        ->and(textsOf($document))->toBe(['é😀', 'ab', '']);
})->with([
    'UTF-8' => ["\xC3\xA9\xF0\x9F\x98\x80\nab\n", Encoding::UTF_8, false],
    'UTF-8 with a mark' => ["\xEF\xBB\xBF\xC3\xA9\xF0\x9F\x98\x80\nab\n", Encoding::UTF_8, true],
    'UTF-16 LE with a mark' => ["\xFF\xFE\xE9\0\x3D\xD8\0\xDE\n\0a\0b\0\n\0", Encoding::UTF_16LE, true],
    'UTF-16 BE with a mark' => ["\xFE\xFF\0\xE9\xD8\x3D\xDE\0\0\n\0a\0b\0\n", Encoding::UTF_16BE, true],
]);

it('reads UTF-16 without a mark', function (string $bytes, Encoding $encoding) {
    $document = Document::fromBytes($bytes);

    expect($document->encoding)->toBe($encoding)
        ->and($document->hasByteOrderMark)->toBeFalse()
        ->and(textsAndEndings($document))->toBe([['aé', LineEnding::WINDOWS], ['b', LineEnding::NONE]]);
})->with([
    'little endian' => ["a\0\xE9\0\r\0\n\0b\0", Encoding::UTF_16LE],
    'big endian' => ["\0a\0\xE9\0\r\0\n\0b", Encoding::UTF_16BE],
]);

it('reads Windows-1252, the bytes it gives no character included', function () {
    $document = Document::fromBytes("caf\xE9 \x80 \x93x\x94 \x81\n");

    expect($document->encoding)->toBe(Encoding::WINDOWS_1252)
        ->and($document->isReadOnly())->toBeFalse()
        ->and($document->line(0)->text)->toBe("café € “x” \u{81}");
});

it('takes the encoding it is given over anything the bytes say', function () {
    $bytes = "\xEF\xBB\xBFcaf\xC3\xA9";

    expect(Document::fromBytes($bytes, Encoding::ISO_8859_1)->line(0)->text)->toBe('ï»¿cafÃ©')
        ->and(Document::fromBytes($bytes, Encoding::ISO_8859_1)->hasByteOrderMark)->toBeFalse()
        ->and(Document::fromBytes($bytes, Encoding::UTF_8)->line(0)->text)->toBe('café')
        ->and(Document::fromBytes("\x93\xFA\x96\x7B", Encoding::SHIFT_JIS)->line(0)->text)->toBe('日本');
});

it('says whether the file looked binary', function () {
    expect(Document::fromBytes("\0\0\0\0\x01\x02")->isBinary)->toBeTrue()
        ->and(Document::fromBytes("text\n")->isBinary)->toBeFalse();
});

// Bytes that cannot be decoded

it('replaces what cannot be decoded, remembers the first line of it and can only be read', function (string $bytes, ?Encoding $encoding, array $texts, int $line) {
    $document = Document::fromBytes($bytes, $encoding);

    expect(textsOf($document))->toBe($texts)
        ->and($document->firstDamagedLine)->toBe($line)
        ->and($document->isReadOnly())->toBeTrue()
        ->and($document->toBytes())->toBe($bytes)
        ->and(fn () => $document->replace(0, 'x'))->toThrow(ReadOnlyDocument::class)
        ->and(fn () => $document->insert(0, 'x'))->toThrow(ReadOnlyDocument::class)
        ->and(fn () => $document->delete(0))->toThrow(ReadOnlyDocument::class)
        ->and(textsOf($document))->toBe($texts);
})->with([
    'a file of three bytes' => ["\xE9\nb", null, ["\u{FFFD}", 'b'], 0],
    'a chosen encoding that does not fit' => ["ab\ncaf\xE9 x\n\xFF", Encoding::UTF_8, ['ab', "caf\u{FFFD} x", "\u{FFFD}"], 1],
    'an old form of five bytes' => ["ok\n\xF8\x88\x80\x80\x80", null, ['ok', str_repeat("\u{FFFD}", 5)], 1],
    'a sequence cut off by the end' => ["\xC3\xA9\r\n\xE2\x82", null, ['é', "\u{FFFD}"], 1],
    'half a surrogate pair' => ["\xFF\xFEa\0\n\0\x3D\xD8b\0", null, ['a', "\u{FFFD}b"], 1],
    'an odd byte at the end of UTF-16' => ["\xFF\xFEa\0\n\0b\0c", null, ['a', "b\u{FFFD}"], 1],
    'after a real replacement character' => ["\xEF\xBF\xBD\n\xF8\x88\x80\x80\x80", null, ["\u{FFFD}", str_repeat("\u{FFFD}", 5)], 1],
]);

it('does not take a replacement character in the file for damage', function () {
    $document = Document::fromBytes("a \xEF\xBF\xBD b");

    expect($document->isReadOnly())->toBeFalse()
        ->and($document->firstDamagedLine)->toBeNull();
});

it('can be edited once an encoding that fits is chosen', function () {
    $path = $this->files->write("\xE9\nb");
    $document = Document::read($path, Encoding::WINDOWS_1252);
    $document->replace(1, 'c');

    expect($document->toBytes())->toBe("\xE9\nc");
});

it('sees a byte that is not UTF-8 after the first 64 KB', function () {
    $start = str_repeat("plain ascii text\n", 5000);
    $path = $this->files->write($start."caf\xE9 au lait\n");
    $document = Document::read($path);

    expect($document->encoding)->toBe(Encoding::WINDOWS_1252)
        ->and($document->line(5000)->text)->toBe('café au lait')
        ->and($document->toBytes())->toBe($start."caf\xE9 au lait\n");
});

// Reading from disk

it('says why a file could not be read', function (Closure $path, string $reason) {
    expect(fn () => Document::read($path($this->files)))->toThrow(ReadFailed::class, $reason);
})->with([
    'missing' => [fn (ByteFiles $files) => $files->at('gone.txt'), 'does not exist'],
    'a folder' => [fn (ByteFiles $files) => $files->folder('folder'), 'is not a file'],
    'a pipe, which would never end' => [function (ByteFiles $files) {
        posix_mkfifo($files->at('pipe'), 0600);

        return $files->at('pipe');
    }, 'is not a file'],
    'a link to nothing' => [fn (ByteFiles $files) => $files->link('link', 'gone'), 'does not exist'],
]);

it('comes back byte for byte when nothing was edited', function (string $bytes) {
    $path = $this->files->write($bytes);

    expect(Document::read($path)->toBytes())->toBe($bytes)
        ->and(file_get_contents($path))->toBe($bytes);
})->with([
    'an empty file' => [''],
    'only a UTF-8 mark' => ["\xEF\xBB\xBF"],
    'only a UTF-16 mark' => ["\xFF\xFE"],
    'two marks' => ["\xEF\xBB\xBF\xEF\xBB\xBFa\n"],
    'ASCII with a final newline' => ["a\nb\n"],
    'ASCII without one' => ["a\nb"],
    'Windows endings' => ["a\r\nb\r\n"],
    'Macintosh endings' => ["a\rb\r"],
    'damaged endings' => ["a\r\r\nb\r\r\n"],
    'every ending in one file' => ["a\r\nb\nc\rd\r\r\ne\n\rf\r\r\r\n"],
    'UTF-8' => ["\xC3\xA9 \xF0\x9F\x98\x80 e\xCC\x81\n"],
    'UTF-8 with a mark' => ["\xEF\xBB\xBF\xC3\xA9\r\n"],
    'UTF-16 LE with a mark' => ["\xFF\xFEa\0\r\0\n\0\x3D\xD8\0\xDE"],
    'UTF-16 LE without a mark' => ["a\0\r\0\n\0b\0"],
    'UTF-16 BE with a mark' => ["\xFE\xFF\0a\0\n\xD8\x3D\xDE\0"],
    'UTF-16 BE without a mark' => ["\0a\0\r\0\n\0b"],
    'every byte above 7F in Windows-1252' => ['text '.implode('', array_map(chr(...), range(0x80, 0xFF)))."\n"],
    'an XML declaration' => ["<?xml version=\"1.0\" encoding=\"ISO-8859-2\"?>\n<a>\xB1</a>\n"],
    'an XML declaration that is wrong' => ["<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<a>\xE9</a>\n"],
    'a damaged file of three bytes' => ["\xE9\n\xE9"],
    'half a surrogate pair' => ["\xFF\xFEa\0\x3D\xD8"],
    'an odd byte at the end of UTF-16' => ["\xFF\xFEa\0b"],
    'binary' => ["\0\0\0\x01\xFF\xFE\r\n\0\0"],
    'trailing whitespace and leading tabs' => ["\t a \t\n   \n"],
    'not UTF-8 after the first 64 KB' => [str_repeat("plain\n", 12_000)."caf\xE9 x\n"],
]);

// Editing

it('replaces the text of a line and keeps its ending', function () {
    $document = Document::fromBytes("a\r\nb\nc");
    $document->replace(0, 'x');
    $document->replace(2, 'é');

    expect($document->toBytes())->toBe("x\r\n"."b\n\xC3\xA9");
});

it('inserts a line before another, or after the last', function (string $bytes, int $at, string $after) {
    $document = Document::fromBytes($bytes);
    $document->insert($at, 'x');

    expect($document->toBytes())->toBe($after);
})->with([
    'at the top' => ["a\nb\n", 0, "x\na\nb\n"],
    'in the middle' => ["a\nb\n", 1, "a\nx\nb\n"],
    'before the empty last line' => ["a\nb\n", 2, "a\nb\nx\n"],
    'after the empty last line' => ["a\nb\n", 3, "a\nb\n\nx"],
    'after a last line without an ending' => ["a\nb", 2, "a\nb\nx"],
    'in the style of the file' => ["a\r\nb", 1, "a\r\nx\r\nb"],
    'after the last, in the style of the file' => ["a\rb", 2, "a\rb\rx"],
    'in a mixed file, with the first ending found' => ["a\r\nb\nc\n", 2, "a\r\nb\nx\r\nc\n"],
    'after a damaged ending, with a whole one' => ["a\r\r\nb", 1, "a\r\r\nx\r\nb"],
    'in a file with no ending, with LF' => ['a', 1, "a\nx"],
    'into an empty file' => ['', 0, "x\n"],
]);

it('deletes a line with its ending', function (string $bytes, int $at, string $after) {
    $document = Document::fromBytes($bytes);
    $document->delete($at);

    expect($document->toBytes())->toBe($after);
})->with([
    'the first' => ["a\r\nb\nc", 0, "b\nc"],
    'one in the middle' => ["a\nb\nc", 1, "a\nc"],
    'the last, and the line above becomes the last' => ["a\nb", 1, 'a'],
    'the empty last line, which is the final newline' => ["a\n", 1, 'a'],
    'the only line, which leaves an empty file' => ['a', 0, ''],
]);

it('keeps the ending style true while lines come and go', function () {
    $document = Document::fromBytes("a\r\nb\nc\n");
    $document->delete(0);

    expect($document->isMixed())->toBeFalse()
        ->and($document->endingStyle())->toBe(LineEnding::UNIX);

    $document->delete(2);
    $document->delete(1);

    expect($document->endingStyle())->toBeNull()
        ->and($document->toBytes())->toBe('b');
});

it('keeps the encoding and the mark after an edit', function (string $bytes, string $after) {
    $document = Document::fromBytes($bytes);
    $document->replace(0, 'é');

    expect($document->toBytes())->toBe($after);
})->with([
    'UTF-8 with a mark' => ["\xEF\xBB\xBFa\n", "\xEF\xBB\xBF\xC3\xA9\n"],
    'UTF-16 LE with a mark' => ["\xFF\xFEa\0\n\0", "\xFF\xFE\xE9\0\n\0"],
    'UTF-16 BE without a mark' => ["\0a\0\n\0b", "\0\xE9\0\n\0b"],
    'Windows-1252' => ["a\xE8bc\n", "\xE9\n"],
]);

it('refuses text that is more than one line, or not UTF-8', function (string $text) {
    $document = Document::fromBytes('a');

    expect(fn () => $document->replace(0, $text))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $document->insert(0, $text))->toThrow(InvalidArgumentException::class)
        ->and($document->toBytes())->toBe('a');
})->with([["a\nb"], ["a\r"], ["\xFF"]]);

it('refuses a line that is not there', function () {
    $document = Document::fromBytes("a\n");

    expect(fn () => $document->line(2))->toThrow(OutOfRangeException::class)
        ->and(fn () => $document->line(-1))->toThrow(OutOfRangeException::class)
        ->and(fn () => $document->replace(2, 'x'))->toThrow(OutOfRangeException::class)
        ->and(fn () => $document->insert(3, 'x'))->toThrow(OutOfRangeException::class)
        ->and(fn () => $document->delete(2))->toThrow(OutOfRangeException::class);
});

it('puts other lines in the place of a stretch, each with its own ending', function (string $bytes, int $from, int $count, array $lines, string $after) {
    $document = Document::fromBytes($bytes);
    $document->splice($from, $count, $lines);

    expect($document->toBytes())->toBe($after);
})->with([
    'fewer' => ["a\nb\nc", 0, 2, [new Line('x', LineEnding::WINDOWS)], "x\r\nc"],
    'more' => ["a\nb", 0, 1, [new Line('x', LineEnding::UNIX), new Line('y', LineEnding::MACINTOSH)], "x\ny\rb"],
    'none' => ["a\nb\nc", 1, 1, [], "a\nc"],
    'the end, with a last line that has no ending' => ["a\nb", 1, 1, [new Line('x', LineEnding::UNIX), new Line('y')], "a\nx\ny"],
    'everything' => ["a\nb", 0, 2, [new Line('')], ''],
]);

it('knows the endings in use after other lines were put in', function () {
    $document = Document::fromBytes("a\nb\n");
    $document->splice(1, 0, [new Line('x', LineEnding::WINDOWS)]);

    expect($document->isMixed())->toBeTrue();

    $document->splice(1, 1, []);

    expect($document->isMixed())->toBeFalse();
});

it('changes an ending that would be read as one with the ending below it', function (string $bytes, Closure $edit, string $after) {
    $document = Document::fromBytes($bytes);
    $edit($document);
    $again = Document::fromBytes($document->toBytes());

    expect($document->toBytes())->toBe($after)
        ->and($again->lines())->toEqual($document->lines())
        ->and($again->isMixed())->toBe($document->isMixed());
})->with([
    'delete, in a file of LF' => ["z\na\rb\n\nc", fn (Document $document) => $document->delete(2), "z\na\n\nc"],
    'delete, in a file of CR LF' => ["z\r\na\rb\n\nc", fn (Document $document) => $document->delete(2), "z\r\na\r\n\nc"],
    'delete, in a file of CR' => ["a\rb\n\nc", fn (Document $document) => $document->delete(1), "a\r\rc"],
    'delete, above an empty line with CR LF' => ["z\na\rb\n\r\nc", fn (Document $document) => $document->delete(2), "z\na\n\r\nc"],
    'delete, above an empty line with CR LF in a file of CR' => ["a\rb\n\r\nc", fn (Document $document) => $document->delete(1), "a\r\rc"],
    'delete, with an empty line above that is then in the same place' => ["z\na\r\rb\n\nc", fn (Document $document) => $document->delete(3), "z\na\n\n\nc"],
    'delete, with an empty line below that is then in the same place' => ["a\rb\n\n\nc", fn (Document $document) => $document->delete(1), "a\r\r\rc"],
    'replace, when a line becomes empty' => ["z\na\rb\nc", fn (Document $document) => $document->replace(2, ''), "z\na\n\nc"],
    'insert of an empty line' => ["z\na\rc", fn (Document $document) => $document->insert(2, ''), "z\na\n\nc"],
    'insert after an empty last line, which gets an ending' => ["z\na\r", fn (Document $document) => $document->insert(3, 'x'), "z\na\n\nx"],
    'splice, at its top' => ["z\na\rb\nc", fn (Document $document) => $document->splice(2, 1, [new Line('', LineEnding::UNIX)]), "z\na\n\nc"],
    'splice, at its bottom' => ["z\nb\n\nc", fn (Document $document) => $document->splice(1, 1, [new Line('a', LineEnding::MACINTOSH)]), "z\na\n\nc"],
    'splice, inside it' => ["z\nb\nc", fn (Document $document) => $document->splice(1, 1, [new Line('a', LineEnding::MACINTOSH), new Line('', LineEnding::WINDOWS)]), "z\na\n\r\nc"],
    'splice of the first line, by the style before it' => ["z\n\nc", fn (Document $document) => $document->splice(0, 1, [new Line('a', LineEnding::MACINTOSH)]), "a\n\nc"],
]);

it('leaves endings alone that are read back as they are', function (string $bytes, string $after) {
    $document = Document::fromBytes($bytes);
    $document->delete(1);

    expect($document->toBytes())->toBe($after)
        ->and(Document::fromBytes($after)->lines())->toEqual($document->lines());
})->with([
    'CR above a line with text' => ["a\rb\nx\nc", "a\rx\nc"],
    'CR above an empty line with CR' => ["a\rb\n\rc", "a\r\rc"],
    'CR above an empty line with a damaged ending' => ["a\rb\n\r\r\nc", "a\r\r\r\nc"],
    'CR above the empty last line' => ["a\rb\n", "a\r"],
    'LF above an empty line with CR' => ["a\nb\n\rc", "a\n\rc"],
]);

it('refuses a stretch that would leave a last line with an ending or another line without one', function (int $from, int $count, array $lines) {
    $document = Document::fromBytes("a\nb\nc");

    expect(fn () => $document->splice($from, $count, $lines))->toThrow(InvalidArgumentException::class)
        ->and($document->toBytes())->toBe("a\nb\nc");
})->with([
    'a line without an ending before the end' => [0, 1, [new Line('x')]],
    'a last line with one' => [2, 1, [new Line('x', LineEnding::UNIX)]],
    'the last line taken out, and the one above keeps its ending' => [2, 1, []],
    'a line after the last, which has no ending' => [3, 0, [new Line('x')]],
    'no line at all' => [0, 3, []],
    'text of two lines' => [0, 1, [new Line("x\ny", LineEnding::UNIX)]],
    'text that is not UTF-8' => [0, 1, [new Line("\xFF", LineEnding::UNIX)]],
]);

it('refuses a stretch that is not there, or in a document that can only be read', function () {
    $document = Document::fromBytes("a\nb");

    expect(fn () => $document->splice(1, 2, [new Line('x')]))->toThrow(OutOfRangeException::class)
        ->and(fn () => $document->splice(-1, 1, []))->toThrow(OutOfRangeException::class)
        ->and(fn () => Document::fromBytes("\xE9\nb")->splice(1, 1, [new Line('x')]))->toThrow(ReadOnlyDocument::class);
});

it('splits text into lines, each with the ending it was given', function () {
    expect(Document::split("a\r\nb\n"))->toEqual([new Line('a', LineEnding::WINDOWS), new Line('b', LineEnding::UNIX), new Line('')]);
});

it('can be written in another encoding, and keeps it once told to', function () {
    $document = Document::fromBytes("caf\xE9\n");
    $document->replace(0, 'café Ж');

    expect($document->toBytes(Encoding::UTF_8))->toBe("caf\xC3\xA9 \xD0\x96\n")
        ->and($document->toBytes(Encoding::UTF_16LE))->toStartWith("\xFF\xFEc\0a\0")
        ->and(fn () => $document->toBytes(Encoding::ISO_8859_1))->toThrow(UnwritableText::class, 'ISO-8859-1')
        ->and($document->encoding)->toBe(Encoding::WINDOWS_1252);

    $document->useEncoding(Encoding::UTF_8);

    expect($document->encoding)->toBe(Encoding::UTF_8)
        ->and($document->toBytes())->toBe("caf\xC3\xA9 \xD0\x96\n");
});

it('keeps its byte order mark only while it keeps its encoding', function () {
    $document = Document::fromBytes("\xEF\xBB\xBFa");

    expect($document->toBytes(Encoding::UTF_8))->toBe("\xEF\xBB\xBFa")
        ->and($document->toBytes(Encoding::WINDOWS_1252))->toBe('a');
});

it('does not take another encoding while it holds bytes that could not be read', function () {
    $document = Document::fromBytes("\xE9\nb");

    expect(fn () => $document->toBytes(Encoding::UTF_16LE))->toThrow(ReadOnlyDocument::class)
        ->and(fn () => $document->useEncoding(Encoding::UTF_16LE))->toThrow(ReadOnlyDocument::class);
});

// Characters the encoding cannot hold

it('refuses to write what the encoding cannot hold, and says which characters and where', function () {
    $document = Document::fromBytes("caf\xE9\nb\n");
    $document->replace(1, 'é 😀 Ж € 😀');

    $refusal = null;

    try {
        $document->toBytes();
    } catch (UnwritableText $exception) {
        $refusal = $exception;
    }

    expect($refusal?->encoding)->toBe(Encoding::WINDOWS_1252)
        ->and(array_map(fn ($found) => [$found->character, $found->line, $found->position], $refusal->characters))
        ->toBe([['😀', 1, 3], ['Ж', 1, 8]]);

    $document->replace(1, 'é €');

    expect($document->toBytes())->toBe("caf\xE9\n\xE9 \x80\n");
});

it('does not write a question mark for a character that is lost, nor report one that was typed', function () {
    $document = Document::fromBytes("caf\xE9 ?\n");
    $document->replace(0, 'Ж?');

    expect(fn () => $document->toBytes())->toThrow(UnwritableText::class, 'Ж');
});

// A large file

it('changes nothing but the edited line of twenty thousand', function () {
    $lines = array_map(fn (int $number) => "    \$value{$number} = compute(\$input, {$number}); // línea", range(1, 20_000));
    $path = $this->files->write(implode("\r\n", $lines)."\r\n");
    $document = Document::read($path);
    $document->replace(12_345, 'changed 😀');

    $written = explode("\r\n", $document->toBytes());

    expect($document)->toHaveCount(20_001)
        ->and($written)->toHaveCount(20_001)
        ->and(array_keys(array_diff_assoc($written, [...$lines, ''])))->toBe([12_345])
        ->and($written[12_345])->toBe('changed 😀');
});

it('can be handed over by a worker', function () {
    $document = unserialize(serialize(Document::fromBytes("a\r\n\xC3\xA9")));
    $document->replace(0, 'b');

    expect($document->toBytes())->toBe("b\r\n\xC3\xA9");
});

it('gives a copy that later edits do not reach', function () {
    $document = Document::fromBytes("a\nb");
    $copy = clone $document;
    $document->delete(0);

    expect($copy->toBytes())->toBe("a\nb");
});

// The limit for a very long line

it('gives the beginning of a long line, never cutting through a character', function (string $text, int $limit, string $start) {
    $document = Document::fromBytes($text, Encoding::UTF_8);

    expect($document->line(0)->start($limit))->toBe($start)
        ->and($document->line(0)->isLongerThan($limit))->toBe($start !== $text);
})->with([
    'a line within the limit' => ['abc', 3, 'abc'],
    'a longer one' => ['abcd', 3, 'abc'],
    'outside the Basic Multilingual Plane' => ['ab😀c', 5, 'ab'],
    'a letter with its combining accent' => ["abe\u{301}c", 4, 'ab'],
    'a letter with its accent just fitting' => ["abe\u{301}c", 5, "abe\u{301}"],
    'accents that go on past the limit' => ['e'.str_repeat("\u{301}", 10), 4, "e\u{301}"],
    'a zero before a letter that does not fit' => ["0e\u{301}c", 2, '0'],
    'a tab, which is one character' => ["\t\tab", 2, "\t\t"],
    'nothing' => ['', 5, ''],
]);

it('limits a line to 4,096 bytes when no limit is named', function () {
    $line = Document::fromBytes(str_repeat('x', 10_000))->line(0);

    expect(strlen($line->start()))->toBe(4_096)
        ->and($line->isLongerThan())->toBeTrue();
});
