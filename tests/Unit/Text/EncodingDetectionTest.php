<?php

use App\Text\Encoding;
use App\Text\EncodingDetection;

/**
 * Pairs of bytes with a given number of zeros at even and at odd offsets, the rest being the letter a.
 */
function pairsWithZeros(int $pairs, int $even, int $odd): string
{
    $bytes = '';

    for ($pair = 0; $pair < $pairs; $pair++) {
        $bytes .= ($pair < $even ? "\0" : 'a').($pair < $odd ? "\0" : 'a');
    }

    return $bytes;
}

it('answers with the first rule that applies', function (string $bytes, Encoding $encoding) {
    expect(EncodingDetection::detect($bytes))->toBe($encoding);
})->with([
    '1: the UTF-16 little endian mark' => ["\xFF\xFEa\0b\0", Encoding::UTF_16LE],
    '1: the mark alone, before the length is looked at' => ["\xFF\xFE", Encoding::UTF_16LE],
    '2: the UTF-16 big endian mark' => ["\xFE\xFF\0a\0b", Encoding::UTF_16BE],
    '3: the UTF-8 mark' => ["\xEF\xBB\xBFabc", Encoding::UTF_8],
    '3: the UTF-8 mark, before the bytes are validated' => ["\xEF\xBB\xBFcaf\xE9", Encoding::UTF_8],
    '4: nothing at all' => ['', Encoding::UTF_8],
    '4: three bytes, whatever they are' => ["\xE9t\xE9", Encoding::UTF_8],
    '5: zeros at odd offsets' => ["a\0b\0c\0", Encoding::UTF_16LE],
    '6: zeros at even offsets' => ["\0a\0b\0c", Encoding::UTF_16BE],
    '7: an XML declaration' => ["<?xml version=\"1.0\" encoding=\"ISO-8859-2\"?>\n<a>\xB1</a>", Encoding::ISO_8859_2],
    '7: an XML declaration in single quotes and small letters' => ["<?xml version='1.0' encoding='windows-1251'?><a/>", Encoding::WINDOWS_1251],
    '7: an XML declaration, before the bytes are validated' => ["<?xml version=\"1.0\" encoding=\"UTF-8\"?><a>\xE9</a>", Encoding::UTF_8],
    '8: only ASCII' => ["plain\n", Encoding::UTF_8],
    '9: valid UTF-8' => ["caf\xC3\xA9\n", Encoding::UTF_8],
    '9: a sequence of four bytes' => ["ok \xF0\x9F\x98\x80", Encoding::UTF_8],
    '9: the old form of five bytes' => ["ok \xF8\x88\x80\x80\x80", Encoding::UTF_8],
    '9: the old form of six bytes' => ["ok \xFC\x84\x80\x80\x80\x80", Encoding::UTF_8],
    '9: a sequence cut off by the end, after a whole one' => ["\xC3\xA9 \xE2\x82", Encoding::UTF_8],
    '10: a sequence cut off by the end, and no whole one' => ["caf\xE9", Encoding::WINDOWS_1252],
    '10: a lead byte with no continuation' => ["caf\xE9 au lait", Encoding::WINDOWS_1252],
    '10: a continuation byte alone' => ["\xC3\xA9 and \x80 more", Encoding::WINDOWS_1252],
    '10: the byte FE' => ["\xC3\xA9 and \xFE more", Encoding::WINDOWS_1252],
    '10: the byte FF' => ["\xC3\xA9 and \xFF more", Encoding::WINDOWS_1252],
]);

it('takes zeros for UTF-16 above 60 percent on one side and below 2 percent on the other', function (int $even, int $odd, Encoding $encoding) {
    expect(EncodingDetection::detect(pairsWithZeros(100, $even, $odd)))->toBe($encoding);
})->with([
    [0, 61, Encoding::UTF_16LE],
    [1, 61, Encoding::UTF_16LE],
    [2, 61, Encoding::UTF_8],
    [0, 60, Encoding::UTF_8],
    [61, 0, Encoding::UTF_16BE],
    [61, 1, Encoding::UTF_16BE],
    [61, 2, Encoding::UTF_8],
    [60, 0, Encoding::UTF_8],
    [100, 100, Encoding::UTF_8],
]);

it('counts zeros over the first 65,536 bytes only', function () {
    expect(EncodingDetection::detect(str_repeat("a\0", 32768).str_repeat('aa', 200_000)))->toBe(Encoding::UTF_16LE)
        ->and(EncodingDetection::detect(str_repeat('aa', 32768).str_repeat("a\0", 200_000)))->toBe(Encoding::UTF_8);
});

it('passes over an XML declaration that cannot be followed', function (string $bytes, Encoding $encoding) {
    expect(EncodingDetection::detect($bytes))->toBe($encoding);
})->with([
    'an encoding that is not known' => ["<?xml version=\"1.0\" encoding=\"x-nothing\"?><a>\xE9</a>", Encoding::WINDOWS_1252],
    'UTF-16, which could not have been read as single bytes' => ["<?xml version=\"1.0\" encoding=\"UTF-16LE\"?><a>\xC3\xA9</a>", Encoding::UTF_8],
    'a name past the first 1,024 bytes' => ['<?xml version="1.0"'.str_repeat(' ', 1024)."encoding=\"ISO-8859-2\"?><a>\xE9</a>", Encoding::WINDOWS_1252],
    'a name without quotes' => ["<?xml version=\"1.0\" encoding=ISO-8859-2?><a>\xE9</a>", Encoding::WINDOWS_1252],
    'a declaration that is not at the start' => ["<?php echo '<?xml encoding=\"ISO-8859-2\"?>'; // \xE9.", Encoding::WINDOWS_1252],
    'an encoding named after the declaration' => ["<?xml version=\"1.0\"?><a encoding=\"ISO-8859-2\">\xE9</a>", Encoding::WINDOWS_1252],
]);

it('looks at the whole file, not its first 65,536 bytes', function () {
    $ascii = str_repeat("0123456789abcde\n", 5000);

    expect(EncodingDetection::detect($ascii."caf\xE9 au lait\n"))->toBe(Encoding::WINDOWS_1252)
        ->and(EncodingDetection::detect($ascii."caf\xC3\xA9 au lait\n"))->toBe(Encoding::UTF_8)
        ->and(EncodingDetection::detect("\xC3\xA9".$ascii."\xFF and more\n"))->toBe(Encoding::WINDOWS_1252);
});

it('goes by every byte of a file with old forms in it, to the last', function () {
    $text = str_repeat("a\xC3\xA9\xE2\x82\xAC\xF0\x9F\x98\x80b", 10_000);

    expect(EncodingDetection::detect("\xF8\x88\x80\x80\x80".$text))->toBe(Encoding::UTF_8)
        ->and(EncodingDetection::detect("\xF8\x88\x80\x80\x80".$text."\xFF."))->toBe(Encoding::WINDOWS_1252);
});

it('has a title of its own for every encoding', function () {
    $titles = array_map(fn (Encoding $encoding) => $encoding->title(), Encoding::cases());

    expect($titles)->toContain('Unicode (UTF-8)')->and(array_unique($titles))->toHaveCount(count(Encoding::cases()));
});

it('knows an encoding by the names in common use', function (string $name, ?Encoding $encoding) {
    expect(Encoding::named($name))->toBe($encoding);
})->with([
    ['UTF-8', Encoding::UTF_8],
    ['utf8', Encoding::UTF_8],
    ['latin1', Encoding::ISO_8859_1],
    ['cp1252', Encoding::WINDOWS_1252],
    ['Shift_JIS', Encoding::SHIFT_JIS],
    ['euc-jp', Encoding::EUC_JP],
    ['Big5', Encoding::BIG5],
    ['x-nothing', null],
    ['', null],
]);
