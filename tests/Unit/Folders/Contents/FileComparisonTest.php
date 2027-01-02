<?php

use App\Folders\ContentResult;
use App\Folders\Contents\Fallback;
use App\Folders\Contents\FileComparison;
use App\Folders\Contents\Method;
use App\Folders\Contents\Outcome;
use App\Text\Comparison;
use App\Text\Document;
use App\Text\Importance;
use App\Text\LineResult;
use App\Text\Settings;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;

    $this->compare = fn (string $left, string $right, Method $method, mixed ...$options): Outcome => new FileComparison(
        $this->files->write($left, 'left'),
        $this->files->write($right, 'right'),
        $method,
        ...$options,
    )->compare();
});

afterEach(function () {
    $this->files->remove();
});

it('gives each method its result', function (string $left, string $right, ContentResult $crc, ContentResult $binary, ContentResult $rules) {
    expect(($this->compare)($left, $right, Method::CRC))->toEqual(Outcome::found($crc))
        ->and(($this->compare)($left, $right, Method::BINARY))->toEqual(Outcome::found($binary))
        ->and(($this->compare)($left, $right, Method::RULES))->toEqual(Outcome::found($rules));
})->with([
    'identical' => ["a();\n", "a();\n", ContentResult::BINARY_SAME, ContentResult::BINARY_SAME, ContentResult::BINARY_SAME],
    'both empty' => ['', '', ContentResult::BINARY_SAME, ContentResult::BINARY_SAME, ContentResult::BINARY_SAME],
    'equal size, other bytes' => ["a();\n", "b();\n", ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::IMPORTANT_DIFFERENCES],
    'other size' => ["a();\n", "a();\nb();\n", ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::IMPORTANT_DIFFERENCES],
    'one empty' => ['', "a();\n", ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::IMPORTANT_DIFFERENCES],
    'line endings only' => ["a();\nb();\n", "a();\r\nb();\r\n", ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::RULES_SAME],
    'line endings of one size' => ["a();\nb();\n", "a();\rb();\r", ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::RULES_SAME],
    'encoding only' => ["caf\xC3\xA9 \xE2\x82\xAC", "caf\xE9 \x80", ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::RULES_SAME],
    'whitespace only' => ["if (a) {\n  b();\n}\n", "if (a) {\n\tb();\n}\n", ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::UNIMPORTANT_DIFFERENCES],
    'whitespace and code' => ["  a();\nb();\n", "\ta();\nc();\n", ContentResult::BINARY_DIFFERENT, ContentResult::BINARY_DIFFERENT, ContentResult::IMPORTANT_DIFFERENCES],
    'one checksum for other bytes' => ['plumless', 'buckeroo', ContentResult::BINARY_SAME, ContentResult::BINARY_DIFFERENT, ContentResult::IMPORTANT_DIFFERENCES],
]);

it('finds a difference in any block', function (Method $method, int $at) {
    $bytes = str_repeat('abcdefg', 3);
    $other = $bytes;
    $other[$at] = '!';

    expect(($this->compare)($bytes, $other, $method, blockSize: 4)->result)->toBe(ContentResult::BINARY_DIFFERENT)
        ->and(($this->compare)($bytes, $bytes, $method, blockSize: 4)->result)->toBe(ContentResult::BINARY_SAME);
})->with([Method::CRC, Method::BINARY])->with(['first' => 0, 'end of a block' => 3, 'start of the next' => 4, 'last' => 20]);

it('compares files longer than a block of the usual size', function (Method $method) {
    // Two blocks of 64 KB and a part of a third, in few lines.
    $bytes = str_repeat(str_repeat('x', 999)."\n", 150);

    expect(($this->compare)($bytes, $bytes, $method)->result)->toBe(ContentResult::BINARY_SAME)
        ->and(($this->compare)($bytes, substr($bytes, 0, -2)."!\n", $method)->result)->not->toBe(ContentResult::BINARY_SAME);
})->with(Method::cases());

it('judges the text by the settings it is given', function () {
    $lettersCount = new Settings;
    $lettersDoNot = new Settings(new Importance(caseSensitive: false));

    expect(($this->compare)('$Foo', '$foo', Method::RULES, $lettersCount)->result)->toBe(ContentResult::IMPORTANT_DIFFERENCES)
        ->and(($this->compare)('$Foo', '$foo', Method::RULES, $lettersDoNot)->result)->toBe(ContentResult::UNIMPORTANT_DIFFERENCES);
});

it('compares the bytes, and says so, when either file is not text', function (string $left, string $right) {
    $outcome = ($this->compare)($left, $right, Method::RULES);

    expect($outcome)->toEqual(Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::NOT_TEXT))
        ->and(($this->compare)($left, $left, Method::RULES))->toEqual(Outcome::found(ContentResult::BINARY_SAME));
})->with([
    'both' => ["\x01\x02\x03\x04", "\x01\x02\x03\x05"],
    'the left' => ["\x01\x02\x03\x04", 'text'],
    'the right' => ['text', "\x01\x02\x03\x04"],
]);

it('compares the bytes, and says so, when either file is above the limit for text', function () {
    expect(($this->compare)("ab \n", "ab\t\n", Method::RULES, textLimit: 4))->toEqual(Outcome::found(ContentResult::UNIMPORTANT_DIFFERENCES))
        ->and(($this->compare)("ab \n", "ab\n", Method::RULES, textLimit: 3))->toEqual(Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::TOO_LARGE))
        ->and(($this->compare)("ab\n", "ab \n", Method::RULES, textLimit: 3))->toEqual(Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::TOO_LARGE))
        ->and(($this->compare)("ab \n", "ab \n", Method::RULES, textLimit: 3))->toEqual(Outcome::found(ContentResult::BINARY_SAME));
});

it('compares the bytes, and says so, when the two files have more lines together than the limit', function () {
    // Three lines and four, the empty last line of each included.
    [$left, $right] = ["a\nb\n", "a\r\nb\r\n \r\n"];
    $tooMany = Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::TOO_MANY_LINES);

    expect(($this->compare)($left, $right, Method::RULES, lineLimit: 7))->toEqual(Outcome::found(ContentResult::UNIMPORTANT_DIFFERENCES))
        ->and(($this->compare)($left, $right, Method::RULES, lineLimit: 6))->toEqual($tooMany)
        ->and(($this->compare)($right, $left, Method::RULES, lineLimit: 6))->toEqual($tooMany)
        ->and(($this->compare)($left, $left, Method::RULES, lineLimit: 1))->toEqual(Outcome::found(ContentResult::BINARY_SAME));
});

it('names the size when a pair is above both limits, and the lines before it looks for text', function () {
    expect(($this->compare)("a\nb\n", "a\nc\n", Method::RULES, textLimit: 3, lineLimit: 1)->fallback)->toBe(Fallback::TOO_LARGE)
        ->and(($this->compare)("\x01\n\x02\n", "\x01\n\x03\n", Method::RULES, lineLimit: 1)->fallback)->toBe(Fallback::TOO_MANY_LINES);
});

it('counts no lines for the other methods', function (Method $method) {
    expect(($this->compare)("a\nb\n", "a\nb\n", $method, lineLimit: 1))->toEqual(Outcome::found(ContentResult::BINARY_SAME))
        ->and(($this->compare)("a\nb\n", "a\nc\n", $method, lineLimit: 1))->toEqual(Outcome::found(ContentResult::BINARY_DIFFERENT));
})->with([Method::CRC, Method::BINARY]);

it('goes by the bytes, and says so, when the text hides bytes that could not be decoded', function (string $left, string $right, Outcome $outcome) {
    expect(($this->compare)($left, $right, Method::RULES))->toEqual($outcome);
})->with([
    'no other difference' => ["\xFF\xFEa\0\x00\xD8", "\xFF\xFEa\0\x01\xD8", Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::NOT_DECODABLE)],
    'an unimportant difference besides' => ["\xFF\xFEa\0\x00\xD8", "\xFF\xFE \0a\0\x01\xD8", Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::NOT_DECODABLE)],
    'an important difference besides' => ["\xFF\xFEa\0\x00\xD8", "\xFF\xFEb\0\x01\xD8", Outcome::found(ContentResult::IMPORTANT_DIFFERENCES)],
]);

it('shows an important difference in the text of every pair it calls important', function (string $left, string $right) {
    $outcome = ($this->compare)($left, $right, Method::RULES);
    $opened = Comparison::of(Document::read($this->files->at('left')), Document::read($this->files->at('right')));

    expect($outcome->result === ContentResult::IMPORTANT_DIFFERENCES)->toBe($opened->strongest() === LineResult::IMPORTANT);
})->with([
    'a word' => ["one\ntwo\n", "one\ntoo\n"],
    'a line more' => ["one\n", "one\ntwo\n"],
    'an empty line more' => ["one\n", "one\n\n"],
    'indentation' => ["one\n", "\tone\n"],
    'endings' => ["one\n", "one\r\n"],
]);

it('says a file could not be compared when it is not there or not a file, and opens neither', function (Method $method, Closure $make, string $message) {
    $path = $make($this->files);
    $file = $this->files->write('text', 'right');

    foreach ([[$path, $file], [$file, $path]] as [$left, $right]) {
        $outcome = new FileComparison($left, $right, $method)->compare();

        expect($outcome->result)->toBe(ContentResult::NOT_COMPARABLE)
            ->and($outcome->hasChanged)->toBeFalse()
            ->and($outcome->problem)->toContain($path)
            ->and($outcome->problem)->toContain($message);
    }
})->with(Method::cases())->with([
    'nothing' => [fn (ByteFiles $files) => $files->at('gone'), 'does not exist'],
    'a folder' => [fn (ByteFiles $files) => $files->folder('folder'), 'is not a file'],
    'a link to a file' => [fn (ByteFiles $files) => $files->link('link', $files->write('text', 'target')), 'is not a file'],
    'a pipe' => [function (ByteFiles $files) {
        posix_mkfifo($files->at('pipe'), 0600);

        return $files->at('pipe');
    }, 'is not a file'],
]);

it('follows links when the comparison of folders does', function () {
    $file = $this->files->write('text', 'right');
    $link = $this->files->link('link', $this->files->write('text', 'target'));
    $broken = $this->files->link('broken', 'gone');

    expect(new FileComparison($link, $file, Method::BINARY, followLinks: true)->compare()->result)->toBe(ContentResult::BINARY_SAME)
        ->and(new FileComparison($broken, $file, Method::BINARY, followLinks: true)->compare()->problem)->toContain('does not exist');
});

it('never calls a file it may not read a match', function (Method $method) {
    $left = $this->files->write('text', 'left');
    $right = $this->files->write('text', 'right');
    chmod($right, 0000);
    clearstatcache();
    $open = is_readable($right);

    $outcome = new FileComparison($left, $right, $method)->compare();

    expect($outcome->result)->toBe($open ? ContentResult::BINARY_SAME : ContentResult::NOT_COMPARABLE)
        ->and($outcome->problem)->toBe($open ? null : "The file [{$right}] could not be opened.");
})->with(Method::cases());

it('drops the result of a pair that changed while it was compared', function (Method $method, Closure $change) {
    $left = $this->files->write('text', 'left');
    $right = $this->files->write('text', 'right');
    touch($left, 1000);
    touch($right, 1000);
    $comparison = new FileComparison($left, $right, $method);
    $found = $comparison->decide();

    expect($found->result)->toBe(ContentResult::BINARY_SAME)
        ->and($comparison->confirm($found))->toBe($found);

    $change($left, $right);
    $outcome = $comparison->confirm($found);

    expect($outcome)->toEqual(Outcome::changed())
        ->and($outcome->result)->toBe(ContentResult::NOT_COMPARED)
        ->and($outcome->hasChanged)->toBeTrue()
        ->and($outcome->problem)->not->toBeNull();
})->with(Method::cases())->with([
    'the left was touched' => function (string $left, string $right) {
        touch($left, 1001);
    },
    'the right was touched' => function (string $left, string $right) {
        touch($right, 1001);
    },
    'one grew under its old time' => function (string $left, string $right) {
        file_put_contents($right, 'longer');
        touch($right, 1000);
    },
    'one is gone' => function (string $left, string $right) {
        unlink($left);
    },
]);

it('sees a change made after the comparison began, whatever the bytes then say', function () {
    $left = $this->files->write('text', 'left');
    $right = $this->files->write('text', 'right');
    touch($right, 1000);
    $comparison = new FileComparison($left, $right, Method::BINARY);

    file_put_contents($right, 'other');

    expect($comparison->compare())->toEqual(Outcome::changed());
});

it('gives plain data that crosses to another process', function () {
    foreach ([Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::TOO_LARGE), Outcome::changed(), Outcome::failed('why')] as $outcome) {
        expect(unserialize(serialize($outcome)))->toEqual($outcome);
    }
});
