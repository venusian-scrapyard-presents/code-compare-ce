<?php

use App\Folders\Contents\LineCount;
use App\Text\Document;
use App\Text\Encoding;
use Random\Engine\Mt19937;
use Random\Randomizer;

it('counts as the text engine splits, wherever a block ends', function (string $bytes, int $lines) {
    expect(count(Document::fromBytes($bytes)))->toBe($lines);

    foreach (range(1, 5) as $size) {
        expect(LineCount::of(str_split($bytes, $size)))->toBe($lines);
    }
})->with([
    'nothing' => ['', 1],
    'no ending' => ['abc', 1],
    'Unix' => ["a\nb\n", 3],
    'Windows' => ["a\r\nb\r\n", 3],
    'old Macintosh' => ["a\rb\r", 3],
    'mixed' => ["\n\r\n\r", 4],
    'a Unix ending and then an old one' => ["\n\r", 3],
]);

it('counts one line too many where a carriage return was doubled', function () {
    expect(count(Document::fromBytes("a\r\r\nb")))->toBe(2)
        ->and(LineCount::of(["a\r\r\nb"]))->toBe(3);
});

it('never counts fewer lines than the text engine makes, in any encoding', function (Encoding $encoding) {
    $random = new Randomizer(new Mt19937(4));

    foreach (range(1, 400) as $_) {
        // Bytes that end lines, zeros and lead bytes of longer characters, in every neighbourhood.
        $bytes = $random->getBytesFromString("\r\n\r\n\0\0a\x0D\x0A\x81\x82\x8E\x8F\xA1\xE3\xFE\xD8\x30", 60);

        expect(LineCount::of([$bytes]))->toBeGreaterThanOrEqual(count(Document::fromBytes($bytes, $encoding)));
    }

    $text = $encoding->encode("a\r\nb\nc\rd");
    expect(LineCount::of([$text]))->toBeGreaterThanOrEqual(4);
})->with(Encoding::cases());
