<?php

use App\Text\Editing\EditableComparison;
use App\Text\Editing\Position;
use App\Text\Saving\Backups;
use App\Text\Saving\FileWriter;
use App\Text\Saving\PairSource;
use App\Text\Saving\SaveFailed;
use App\Text\Saving\SaveOutcome;
use App\Text\Side;
use Tests\Fixtures\ByteFiles;

/*
 * Backups on real files in a temporary folder. A save here is anything that answers what came of it, as the
 * save of a side does. The time is given, so the names are known.
 */

beforeEach(function () {
    $this->files = new ByteFiles;
    $this->folder = $this->files->at('backups');
    $this->backups = new Backups($this->folder, keep: 3);
    $this->path = $this->files->write('old');
    $this->at = gmmktime(10, 15, 0, 12, 28, 2026);
    $this->replace = fn (string $bytes, ?string $path = null): Closure => function () use ($bytes, $path): SaveOutcome {
        FileWriter::write($path ?? $this->path, $bytes);

        return SaveOutcome::SAVED;
    };
    $this->names = fn (?string $path = null): array => array_map(basename(...), $this->backups->of($path ?? $this->path));
    $this->texts = fn (?string $path = null): array => array_map(file_get_contents(...), $this->backups->of($path ?? $this->path));
    $this->permissions = function (string $path): int {
        clearstatcache(true, $path);

        return fileperms($path) & 07777;
    };
});

afterEach(function () {
    $this->files->remove();
});

it('copies a file as it is on disk before the save replaces it', function () {
    $outcome = $this->backups->saving($this->path, $this->at, ($this->replace)('new'));
    $backup = $this->folder.'/'.sha1($this->path).'/20261228-101500-file.txt';

    expect($outcome)->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($this->path))->toBe('new')
        ->and($this->backups->of($this->path))->toBe([$backup])
        ->and($this->backups->folderOf($this->path))->toBe(dirname($backup))
        ->and(file_get_contents($backup))->toBe('old')
        ->and(scandir(dirname($backup)))->toBe(['.', '..', basename($backup)])
        ->and(scandir($this->files->path))->toBe(['.', '..', 'backups', 'file.txt']);
});

it('copies every byte, whatever they are', function () {
    $bytes = random_bytes(300_000)."\0\xFF\r\n";
    file_put_contents($this->path, $bytes);
    $this->backups->saving($this->path, $this->at, ($this->replace)(''));

    expect(($this->texts)())->toBe([$bytes]);
});

it('makes its folders and its backups for the user alone, whatever the file allows', function (int $permissions) {
    chmod($this->path, $permissions);
    $this->backups->saving($this->path, $this->at, ($this->replace)('new'));
    $backup = $this->backups->of($this->path)[0];

    expect(($this->permissions)($this->folder))->toBe(0700)
        ->and(($this->permissions)(dirname($backup)))->toBe(0700)
        ->and(($this->permissions)($backup))->toBe(0600)
        ->and(($this->permissions)($this->path))->toBe($permissions);
})->with([0644, 0755, 0600]);

it('names a backup by the time in UTC, wherever the app is', function () {
    $zone = date_default_timezone_get();
    date_default_timezone_set('America/New_York');

    try {
        $this->backups->saving($this->path, $this->at, ($this->replace)('new'));
    } finally {
        date_default_timezone_set($zone);
    }

    expect(($this->names)())->toBe(['20261228-101500-file.txt']);
});

it('gives the saves of one second a name each, the later with the higher number', function (string $name) {
    $path = $this->files->write('zero', $name);

    foreach (['one', 'two', 'three'] as $bytes) {
        $this->backups->saving($path, $this->at, ($this->replace)($bytes, $path));
    }

    expect(($this->names)($path))->toBe(["20261228-101500-3-{$name}", "20261228-101500-2-{$name}", "20261228-101500-{$name}"])
        ->and(($this->texts)($path))->toBe(['two', 'one', 'zero']);
})->with(['notes.txt', '2-notes.txt', '20261228-101500-notes.txt', 'no extension', '.hidden']);

it('keeps the newest backups of a file and deletes the older ones', function () {
    $other = $this->files->write('other', 'other.txt');
    $this->backups->saving($other, $this->at, ($this->replace)('new', $other));

    foreach (['one', 'two', 'three', 'four', 'five'] as $second => $bytes) {
        $this->backups->saving($this->path, $this->at + $second, ($this->replace)($bytes));
    }

    expect(($this->names)())->toBe(['20261228-101504-file.txt', '20261228-101503-file.txt', '20261228-101502-file.txt'])
        ->and(($this->texts)())->toBe(['four', 'three', 'two'])
        ->and(scandir($this->backups->folderOf($this->path)))->toHaveCount(5)
        ->and(($this->texts)($other))->toBe(['other']);
});

it('takes the newest to be the latest by name, in whatever order they were written', function () {
    $this->backups->saving($this->path, $this->at + 60, ($this->replace)('one'));
    $this->backups->saving($this->path, $this->at, ($this->replace)('two'));
    $this->backups->saving($this->path, $this->at + 30, ($this->replace)('three'));
    $this->backups->saving($this->path, $this->at + 90, ($this->replace)('four'));

    expect(($this->names)())->toBe(['20261228-101630-file.txt', '20261228-101600-file.txt', '20261228-101530-file.txt'])
        ->and(($this->texts)())->toBe(['three', 'old', 'two']);
});

it('counts on within a second past the backups it has deleted', function () {
    $backups = new Backups($this->folder, keep: 1);

    foreach (['one', 'two', 'three'] as $bytes) {
        $backups->saving($this->path, $this->at, ($this->replace)($bytes));
    }

    expect(($this->names)())->toBe(['20261228-101500-3-file.txt'])
        ->and(($this->texts)())->toBe(['two']);
});

it('keeps five by itself, and never fewer than one', function () {
    foreach (range(1, 7) as $second) {
        new Backups($this->folder)->saving($this->path, $this->at + $second, ($this->replace)("{$second}"));
    }

    expect(new Backups($this->folder)->keep)->toBe(5)
        ->and(($this->names)())->toHaveCount(5)
        ->and(fn () => new Backups($this->folder, 0))->toThrow(InvalidArgumentException::class);
});

it('leaves what else is in its folders alone', function () {
    $this->backups->saving($this->path, $this->at, ($this->replace)('one'));
    $folder = $this->backups->folderOf($this->path);

    foreach (['notes.txt', '20261228-101500-other.txt', '20261228-1015-file.txt', '20261228-101500-x-file.txt', '.hidden-file.txt'] as $name) {
        file_put_contents("{$folder}/{$name}", 'theirs');
    }

    foreach (range(1, 4) as $second) {
        $this->backups->saving($this->path, $this->at + $second, ($this->replace)('more'));
    }

    expect(($this->names)())->toBe(['20261228-101504-file.txt', '20261228-101503-file.txt', '20261228-101502-file.txt'])
        ->and(array_values(array_diff(scandir($folder), ['.', '..'], ($this->names)())))
        ->toBe(['.hidden-file.txt', '20261228-1015-file.txt', '20261228-101500-other.txt', '20261228-101500-x-file.txt', 'notes.txt']);
});

it('leaves no backup when the save did not replace the file', function (SaveOutcome $outcome) {
    expect($this->backups->saving($this->path, $this->at, fn () => $outcome))->toBe($outcome)
        ->and($this->backups->of($this->path))->toBe([])
        ->and(file_exists($this->backups->folderOf($this->path)))->toBeFalse()
        ->and(file_get_contents($this->path))->toBe('old');
})->with([SaveOutcome::NOT_MODIFIED, SaveOutcome::CHANGED_ON_DISK, SaveOutcome::WRITE_PROTECTED]);

it('leaves no backup when the save fails, and deletes none for it', function () {
    $this->backups->saving($this->path, $this->at, ($this->replace)('kept'));
    $failing = fn () => throw SaveFailed::notWritable($this->path);

    expect(fn () => $this->backups->saving($this->path, $this->at + 1, $failing))->toThrow(SaveFailed::class, 'nothing can be written there')
        ->and(($this->names)())->toBe(['20261228-101500-file.txt'])
        ->and(scandir($this->backups->folderOf($this->path)))->toHaveCount(3)
        ->and(file_get_contents($this->path))->toBe('kept');
});

it('has nothing to back up where the save makes the file', function () {
    $path = $this->files->at('new.txt');

    expect($this->backups->saving($path, $this->at, ($this->replace)('text', $path)))->toBe(SaveOutcome::SAVED)
        ->and(file_get_contents($path))->toBe('text')
        ->and($this->backups->of($path))->toBe([])
        ->and(file_exists($this->folder))->toBeFalse();
});

it('leaves a folder at the path to the save', function () {
    $path = $this->files->folder('folder');
    $save = fn () => FileWriter::write($path, 'text');

    expect(fn () => $this->backups->saving($path, $this->at, $save))->toThrow(SaveFailed::class, 'is not a file')
        ->and(file_exists($this->folder))->toBeFalse();
});

it('does not let the save happen when the backup cannot be written', function (Closure $arrange) {
    $backups = $arrange($this->files, $this->path);
    $before = scandir($this->files->path);
    $wasTried = false;
    $save = function () use (&$wasTried): SaveOutcome {
        $wasTried = true;

        return SaveOutcome::SAVED;
    };

    expect(fn () => $backups->saving($this->path, $this->at, $save))->toThrow(SaveFailed::class, 'its backup could not be written')
        ->and($wasTried)->toBeFalse()
        ->and(scandir($this->files->path))->toBe($before)
        ->and($backups->of($this->path))->toBe([]);

    chmod($this->path, 0644);
    expect(file_get_contents($this->path))->toBe('old');
})->with([
    'the folder cannot be made' => [function (ByteFiles $files) {
        chmod($files->folder('locked'), 0555);

        return new Backups($files->at('locked/backups'));
    }],
    'a file is where the folder would be' => [fn (ByteFiles $files) => new Backups($files->write('', 'taken'))],
    'the folder takes nothing' => [function (ByteFiles $files) {
        chmod($files->folder('backups'), 0555);

        return new Backups($files->at('backups'));
    }],
    'the folder of the file takes nothing' => [function (ByteFiles $files, string $path) {
        $backups = new Backups($files->at('backups'));
        chmod($files->folder('backups/'.basename($backups->folderOf($path))), 0555);

        return $backups;
    }],
    'the file cannot be read' => [function (ByteFiles $files, string $path) {
        chmod($path, 0000);

        return new Backups($files->at('backups'));
    }],
]);

it('says which file and which folder when the backup cannot be written', function () {
    $backups = new Backups($this->files->write('', 'taken'));

    expect(fn () => $backups->saving($this->path, $this->at, ($this->replace)('new')))
        ->toThrow(SaveFailed::class, "The file [{$this->path}] could not be saved: its backup could not be written in the folder [{$this->files->at('taken')}].");
});

it('follows a link to the bytes, and names the backup by the link', function () {
    $this->files->folder('there');
    $target = $this->files->write('target', 'there/target.txt');
    $link = $this->files->link('link.txt', 'there/target.txt');
    $this->backups->saving($link, $this->at, ($this->replace)('new', $link));

    expect($this->backups->of($link))->toBe([$this->folder.'/'.sha1($link).'/20261228-101500-link.txt'])
        ->and(($this->texts)($link))->toBe(['target'])
        ->and(is_link($this->backups->of($link)[0]))->toBeFalse()
        ->and(file_get_contents($target))->toBe('new')
        ->and($this->backups->of($target))->toBe([]);
});

it('keeps the backups of a path that is not absolute with those of the same file', function () {
    $from = getcwd();
    chdir($this->files->path);

    try {
        $this->backups->saving('file.txt', $this->at, ($this->replace)('new'));
    } finally {
        chdir($from);
    }

    expect(($this->texts)())->toBe(['old']);
});

describe('around the save of a side', function () {
    beforeEach(function () {
        $this->editing = new EditableComparison(new PairSource($this->path, $this->files->write("x\n", 'right.txt'))->read());
        $this->editing->insert(Side::LEFT, Position::inLine(0), 'mine ');
        $this->save = fn (array $confirmed = []): SaveOutcome => $this->backups->saving(
            $this->path, $this->at, fn () => $this->editing->save(Side::LEFT, $confirmed),
        );
    });

    it('keeps what the file held', function () {
        expect(($this->save)())->toBe(SaveOutcome::SAVED)
            ->and(file_get_contents($this->path))->toBe('mine old')
            ->and(($this->texts)())->toBe(['old'])
            ->and($this->editing->isModified(Side::LEFT))->toBeFalse();
    });

    it('keeps what another program wrote, once the user has said to replace it', function () {
        file_put_contents($this->path, 'theirs');
        touch($this->path, time() + 10);

        expect(($this->save)())->toBe(SaveOutcome::CHANGED_ON_DISK)
            ->and($this->backups->of($this->path))->toBe([])
            ->and(($this->save)([SaveOutcome::CHANGED_ON_DISK]))->toBe(SaveOutcome::SAVED)
            ->and(file_get_contents($this->path))->toBe('mine old')
            ->and(($this->texts)())->toBe(['theirs']);
    });

    it('keeps nothing of a side that has nothing to save', function () {
        ($this->save)();

        expect(($this->save)())->toBe(SaveOutcome::NOT_MODIFIED)
            ->and(($this->texts)())->toBe(['old']);
    });
});
