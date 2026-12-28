<?php

use App\Folders\TemporaryName;
use App\Text\Saving\FileWriter;
use Tests\Fixtures\WrittenPaths;

it('makes a hidden name of sixteen hexadecimal digits, another each time', function () {
    $names = array_map(fn () => TemporaryName::make(), range(1, 20));

    expect($names)->each->toMatch('/\A\.codecompare-[0-9a-f]{16}\z/')
        ->and(array_unique($names))->toHaveCount(20);
});

it('recognizes the names it makes', function () {
    expect(TemporaryName::matches(TemporaryName::make()))->toBeTrue()
        ->and(TemporaryName::matches('.codecompare-0123456789abcdef'))->toBeTrue();
});

it('takes no other name for one of its own', function (string $name) {
    expect(TemporaryName::matches($name))->toBeFalse();
})->with([
    'a word after the dash' => '.codecompare-notes',
    'too few digits' => '.codecompare-0123',
    'too many digits' => '.codecompare-0123456789abcdef0',
    'something before the dot' => 'x.codecompare-0123456789abcdef',
    'something after the digits' => '.codecompare-0123456789abcdef.txt',
    'a line end after the digits' => ".codecompare-0123456789abcdef\n",
    'capital digits' => '.codecompare-0123456789ABCDEF',
    'a letter that is no digit' => '.codecompare-0123456789abcdeg',
    'no dot' => 'codecompare-0123456789abcdef',
    'the beginning alone' => '.codecompare-',
    'nothing' => '',
]);

it('is the name a saved text is written under before it is put in its place', function () {
    $folder = WrittenPaths::begin();

    try {
        FileWriter::write("{$folder}/file.txt", 'text');
    } finally {
        WrittenPaths::end();
    }

    expect(WrittenPaths::$files)->toBe(["{$folder}/file.txt" => 'text'])
        ->and(WrittenPaths::$opened)->toHaveCount(1)
        ->and(dirname(WrittenPaths::$opened[0]))->toBe($folder)
        ->and(TemporaryName::matches(basename(WrittenPaths::$opened[0])))->toBeTrue();
});
