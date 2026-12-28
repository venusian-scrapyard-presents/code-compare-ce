<?php

use App\Text\Saving\FileStamp;
use App\Text\Saving\FileWriter;
use App\Text\Saving\SaveFailed;
use Tests\Fixtures\ByteFiles;

beforeEach(function () {
    $this->files = new ByteFiles;
});

afterEach(function () {
    $this->files->remove();
});

function permissionsOf(string $path): int
{
    clearstatcache(true, $path);

    return fileperms($path) & 07777;
}

it('replaces the bytes of a file and keeps its permissions', function (int $permissions) {
    $path = $this->files->write('old and longer');
    chmod($path, $permissions);
    $stamp = FileWriter::write($path, "new\0\xFF");

    expect(file_get_contents($path))->toBe("new\0\xFF")
        ->and(permissionsOf($path))->toBe($permissions)
        ->and($stamp)->toEqual(FileStamp::of($path))
        ->and($stamp->size)->toBe(5)
        ->and(scandir($this->files->path))->toBe(['.', '..', 'file.txt']);
})->with([0600, 0644, 0755, 0664]);

it('writes a new file beside the old one, so a reader of the old one is not disturbed', function () {
    $path = $this->files->write('old');
    $reader = fopen($path, 'rb');
    FileWriter::write($path, 'new');

    expect(stream_get_contents($reader))->toBe('old')
        ->and(file_get_contents($path))->toBe('new');

    fclose($reader);
});

it('makes a file that was not there, with the permissions any new file gets', function () {
    $other = $this->files->write('', 'other.txt');
    $path = $this->files->at('new.txt');
    FileWriter::write($path, 'text');

    expect(file_get_contents($path))->toBe('text')
        ->and(permissionsOf($path))->toBe(permissionsOf($other));
});

it('follows a symbolic link to its target and leaves the link alone', function (string $link, string $points) {
    $this->files->folder('there');
    $target = $this->files->write('old', 'there/target.txt');
    chmod($target, 0640);
    $this->files->link('there/second', 'target.txt');
    $path = $this->files->link($link, $points);
    FileWriter::write($path, 'new');

    expect(is_link($path))->toBeTrue()
        ->and(readlink($path))->toBe($points)
        ->and(is_link($target))->toBeFalse()
        ->and(file_get_contents($target))->toBe('new')
        ->and(permissionsOf($target))->toBe(0640);
})->with([
    'by a relative path' => ['link', 'there/target.txt'],
    'through another link' => ['link', 'there/second'],
]);

it('makes the target of a link that points to nothing yet', function () {
    $path = $this->files->link('link', 'later.txt');
    FileWriter::write($path, 'new');

    expect(is_link($path))->toBeTrue()
        ->and(file_get_contents($this->files->at('later.txt')))->toBe('new');
});

it('says when a path cannot be written, and leaves nothing behind', function (Closure $path) {
    $path = $path($this->files);
    $before = scandir($this->files->path);

    expect(fn () => FileWriter::write($path, 'new'))->toThrow(SaveFailed::class)
        ->and(scandir($this->files->path))->toBe($before);
})->with([
    'in a folder that is not there' => [fn (ByteFiles $files) => $files->at('gone/file.txt')],
    'where a folder is' => [fn (ByteFiles $files) => $files->folder('folder')],
    'a link that goes round in a circle' => [function (ByteFiles $files) {
        $files->link('one', 'two');

        return $files->link('two', 'one');
    }],
]);

it('knows whether a path can be written, and whether its file is write-protected', function () {
    $path = $this->files->write('text');

    expect(FileWriter::canWrite($path))->toBeTrue()
        ->and(FileWriter::canWrite($this->files->at('new.txt')))->toBeTrue()
        ->and(FileWriter::canWrite($this->files->at('gone/file.txt')))->toBeFalse()
        ->and(FileWriter::isProtected($path))->toBeFalse()
        ->and(FileWriter::isProtected($this->files->at('new.txt')))->toBeFalse();

    chmod($path, 0444);

    expect(FileWriter::isProtected($path))->toBeTrue();
});

it('can replace a write-protected file, which stays protected', function () {
    $path = $this->files->write('old');
    chmod($path, 0444);
    FileWriter::write($path, 'new');

    expect(file_get_contents($path))->toBe('new')
        ->and(permissionsOf($path))->toBe(0444);
});
