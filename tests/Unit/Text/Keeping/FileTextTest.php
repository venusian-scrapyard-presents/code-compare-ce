<?php

use App\Text\Document;
use App\Text\Encoding;
use App\Text\EncodingDetection;
use App\Text\Keeping\FileText;
use Tests\Fixtures\ByteFiles;

/*
 * A file read a piece at a time has to come out as one read at once, wherever a piece happens to end.
 */

beforeEach(function () {
    $this->files = new ByteFiles;
});

afterEach(function () {
    $this->files->remove();
});

/**
 * Text in an encoding, with every ending and characters of several bytes.
 */
function mixedText(int $seed, Encoding $encoding): string
{
    mt_srand($seed);
    $letters = match ($encoding) {
        Encoding::SHIFT_JIS, Encoding::EUC_JP => 'あ表ソ',
        Encoding::GB18030, Encoding::BIG5 => '中文字',
        Encoding::WINDOWS_1252 => 'éÄ€',
        default => 'é中😀',
    };
    $text = '';

    for ($line = 0; $line < 40; $line++) {
        $text .= str_repeat(mb_substr($letters, mt_rand(0, 2), 1), mt_rand(0, 4)).str_repeat('a', mt_rand(0, 9)).["\n", "\r\n", "\r", "\r\r\n", "\u{0A41}\u{0100}\u{0A41}x\n"][mt_rand(0, $encoding->isUtf16() ? 4 : 3)];
    }

    return $encoding->encode($text.'end');
}

it('gives pieces that are decoded one by one as the whole is', function (Encoding $encoding, int $seed) {
    $bytes = mixedText($seed, $encoding);
    $path = $this->files->write($bytes, 'text.txt');

    foreach ([2, 6, 64, 1_000] as $size) {
        $pieces = iterator_to_array(new FileText($path, $size)->pieces($encoding), false);

        expect(implode('', $pieces))->toBe($bytes)
            ->and(implode('', array_map($encoding->decode(...), $pieces)))->toBe($encoding->decode($bytes))
            ->and(array_merge(...array_map(fn (string $piece, int $place) => $place === count($pieces) - 1
                ? Document::split($encoding->decode($piece))
                : array_slice(Document::split($encoding->decode($piece)), 0, -1), $pieces, array_keys($pieces))))
            ->toEqual(Document::split($encoding->decode($bytes)));
    }
})->with([Encoding::UTF_8, Encoding::UTF_16LE, Encoding::UTF_16BE, Encoding::WINDOWS_1252, Encoding::SHIFT_JIS, Encoding::GB18030, Encoding::BIG5])->with([1, 2, 3]);

it('leaves the bytes of a mark out', function () {
    $path = $this->files->write("\xEF\xBB\xBFone\ntwo", 'marked.txt');

    expect(implode('', iterator_to_array(new FileText($path, 2)->pieces(Encoding::UTF_8, 3), false)))->toBe("one\ntwo");
});

it('is not taken in by two characters in UTF-16 that have the bytes of a line ending between them', function (Encoding $encoding, string $text) {
    $path = $this->files->write($encoding->encode("{$text}\n{$text}{$text}{$text}"), 'text.txt');

    expect(iterator_to_array(new FileText($path, 1_000)->pieces($encoding), false))
        ->toBe([$encoding->encode("{$text}\n"), $encoding->encode($text.$text.$text)]);
})->with([
    [Encoding::UTF_16LE, "\u{0A41}\u{0100}"],
    [Encoding::UTF_16BE, "\u{0100}\u{0A41}"],
]);

it('finds the encoding of blocks as of the whole', function (string $bytes, Encoding $encoding = Encoding::UTF_8) {
    foreach ([1, 2, 3, 5] as $size) {
        expect(EncodingDetection::ofBlocks($bytes, str_split($bytes, $size)))->toBe($encoding);
    }

    expect(EncodingDetection::detect($bytes))->toBe($encoding);
})->with([
    'ASCII' => 'plain text',
    'UTF-8' => 'é中😀 text',
    'a sequence cut off' => "text é\xF0\x9F",
    'ASCII and a sequence cut off' => ["text\xC3", Encoding::WINDOWS_1252],
    'an old form of five bytes' => "text \xF8\x88\x80\x80\x80 more",
    'Windows-1252' => ["caf\xE9 au lait", Encoding::WINDOWS_1252],
    'Windows-1252 late' => [str_repeat('é', 20)."\xE9 x", Encoding::WINDOWS_1252],
]);

it('reads the same document from a file as from its bytes', function (string $bytes) {
    $read = Document::read($this->files->write($bytes, 'file.txt'));
    $whole = Document::fromBytes($bytes);

    expect($read->lines())->toEqual($whole->lines())
        ->and([$read->encoding, $read->hasByteOrderMark, $read->isBinary, $read->firstDamagedLine, $read->isMixed()])
        ->toBe([$whole->encoding, $whole->hasByteOrderMark, $whole->isBinary, $whole->firstDamagedLine, $whole->isMixed()])
        ->and($read->toBytes())->toBe($bytes)
        ->and($read->hasBytesOf($whole))->toBeTrue()
        ->and($read->hasBytesOf(Document::fromBytes("{$bytes}x")))->toBeFalse();
})->with([
    'empty' => '',
    'with a mark' => "\xEF\xBB\xBFone\r\ntwo\n",
    'damaged, with a mark' => "\xEF\xBB\xBFone\ntwo \xFF\nthree",
    'UTF-16' => "\xFF\xFEa\0\n\0b\0",
    'binary' => str_repeat("\1\2\3", 50),
]);

it('finds the first damaged line in a later piece', function () {
    $good = str_repeat("a good line\n", 800_000);
    $read = Document::read($this->files->write("é\n{$good}bad \xFF\xE9\n", 'damaged.txt'), Encoding::UTF_8);

    expect($read->firstDamagedLine)->toBe(800_001)->and($read->isReadOnly())->toBeTrue();
});
