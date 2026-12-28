<?php

use App\Folders\Deletion\Removal;
use App\Folders\Deletion\Task;
use App\Folders\EntryKind;
use Tests\Fixtures\TwoFolders;

beforeEach(function () {
    $this->folders = new TwoFolders;

    // The task of deleting something on the left as the folders show it now.
    $this->task = function (string $path): Task {
        $at = $this->folders->at("left/{$path}");
        $stat = lstat($at);

        return match (true) {
            is_link($at) => new Task(EntryKind::LINK, $this->folders->at('left'), $path),
            is_dir($at) => new Task(EntryKind::FOLDER, $this->folders->at('left'), $path),
            default => new Task(EntryKind::FILE, $this->folders->at('left'), $path, $stat['size'], $stat['mtime']),
        };
    };
    $this->delete = fn (Task $task) => new Removal($task)->carryOut();
});

afterEach(fn () => $this->folders->remove());

it('deletes a file that is as the folders showed it', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('left/src/b.txt', 'two');
    $outcome = ($this->delete)(($this->task)('src/a.txt'));

    expect($outcome->isDone())->toBeTrue()
        ->and(array_keys($this->folders->contents('left')))->toBe(['src/', 'src/b.txt']);
});

it('keeps a file that has another size or time than the folders showed', function () {
    $path = $this->folders->write('left/a.txt', 'one');
    $task = ($this->task)('a.txt');

    file_put_contents($path, 'one and more');
    expect(($this->delete)($task)->problem)->toBe('It has changed since the folders were read.');

    file_put_contents($path, 'two');
    touch($path, 2_000_000);
    expect(($this->delete)($task)->problem)->toBe('It has changed since the folders were read.')
        ->and(file_get_contents($path))->toBe('two');
});

it('keeps what has become something else', function () {
    $this->folders->write('left/a', 'one');
    $task = ($this->task)('a');
    unlink($this->folders->at('left/a'));
    $this->folders->folder('left/a');
    $this->folders->write('left/a/inside.txt', 'kept');

    expect(($this->delete)($task)->problem)->toBe('It has become something else since the folders were read.')
        ->and(array_keys($this->folders->contents('left')))->toBe(['a/', 'a/inside.txt']);
});

it('takes what is gone already for deleted', function () {
    $this->folders->write('left/a.txt', 'one');
    $task = ($this->task)('a.txt');
    unlink($this->folders->at('left/a.txt'));

    expect(($this->delete)($task)->isDone())->toBeTrue();
});

it('deletes a link and leaves what it leads to', function () {
    $this->folders->write('right/kept.txt', 'kept');
    $this->folders->folder('right/dir');
    $this->folders->link('left/to-file', $this->folders->at('right/kept.txt'));
    $this->folders->link('left/to-folder', $this->folders->at('right/dir'));

    expect(($this->delete)(($this->task)('to-file'))->isDone())->toBeTrue()
        ->and(($this->delete)(($this->task)('to-folder'))->isDone())->toBeTrue()
        ->and(array_keys($this->folders->contents('left')))->toBe([])
        ->and(array_keys($this->folders->contents('right')))->toBe(['dir/', 'kept.txt']);
});

it('takes an empty folder away, with the file the Finder keeps in it', function () {
    $this->folders->folder('left/empty');
    $this->folders->folder('left/seen');
    $this->folders->write('left/seen/.DS_Store', 'finder');

    expect(($this->delete)(($this->task)('empty'))->isDone())->toBeTrue()
        ->and(($this->delete)(($this->task)('seen'))->isDone())->toBeTrue()
        ->and(array_keys($this->folders->contents('left')))->toBe([]);
});

it('keeps a folder that holds anything else, and everything in it', function () {
    $this->folders->write('left/src/.DS_Store', 'finder');
    $this->folders->write('left/src/new.txt', 'came after the folders were read');

    expect(($this->delete)(($this->task)('src'))->problem)->toBe('It still holds “new.txt”, which was not deleted.')
        ->and(array_keys($this->folders->contents('left')))->toBe(['src/', 'src/.DS_Store', 'src/new.txt']);
});

it('deletes nothing through a link that has taken the place of a folder', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('right/other/a.txt', 'one');
    $task = ($this->task)('src/a.txt');
    unlink($this->folders->at('left/src/a.txt'));
    rmdir($this->folders->at('left/src'));
    $this->folders->link('left/src', $this->folders->at('right/other'));

    expect(($this->delete)($task)->problem)->toContain('is a link now')
        ->and(array_keys($this->folders->contents('right')))->toBe(['other/', 'other/a.txt']);
});

it('refuses a path that leads out of the base folder', function () {
    $this->folders->write('right/a.txt', 'one');
    $task = new Task(EntryKind::FILE, $this->folders->at('left'), '../right/a.txt', 3, 1_000_000);

    expect(($this->delete)($task)->isDone())->toBeFalse()
        ->and(array_keys($this->folders->contents('right')))->toBe(['a.txt']);
});
