<?php

use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Outcome;
use App\Folders\Transfers\SystemCopy;
use App\Folders\Transfers\Task;
use App\Folders\Transfers\Transfer;
use App\Folders\Transfers\TransferFailed;
use Tests\Fixtures\TwoFolders;

beforeEach(function () {
    $this->folders = new TwoFolders;
    $this->at = fn (string $name) => $this->folders->at($name);
    $this->carry = fn (string $path, Action $action = Action::COPY, bool $expectsNothing = false): Outcome => new Transfer($this->folders->task($path, $action, $expectsNothing))->carryOut();

    // The system's copy, with something else happening right after it.
    $this->disturbed = fn (Closure $then) => new class($then) extends SystemCopy
    {
        public function __construct(private readonly Closure $then) {}

        public function copy(string $from, string $to, bool $isLink): void
        {
            parent::copy($from, $to, $isLink);
            ($this->then)($to);
        }
    };
});

afterEach(fn () => $this->folders->remove());

it('copies a file to the same place, making the folders above it', function () {
    $this->folders->write('left/src/deep/a.txt', 'one', 1_234_567);
    chmod(($this->at)('left/src/deep/a.txt'), 0640);
    chmod(($this->at)('left/src/deep'), 0750);
    $outcome = ($this->carry)('src/deep/a.txt');
    clearstatcache();

    expect($outcome)->toEqual(Outcome::done(3, 1_234_567))
        ->and($this->folders->contents('right'))->toBe(['src/' => '/', 'src/deep/' => '/', 'src/deep/a.txt' => 'one'])
        ->and(filemtime(($this->at)('right/src/deep/a.txt')))->toBe(1_234_567)
        ->and(fileperms(($this->at)('right/src/deep/a.txt')) & 0777)->toBe(0640)
        ->and(fileperms(($this->at)('right/src/deep')) & 0777)->toBe(0750)
        ->and(file_get_contents(($this->at)('left/src/deep/a.txt')))->toBe('one');
});

it('replaces a file in one move, so that who has it open keeps the old one', function () {
    $this->folders->write('left/a.txt', 'new');
    $this->folders->write('right/a.txt', 'the old one');
    $open = fopen(($this->at)('right/a.txt'), 'r');

    expect(($this->carry)('a.txt')->problem)->toBeNull()
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'new'])
        ->and(stream_get_contents($open))->toBe('the old one');
    fclose($open);
});

it('replaces a file marked as not to be written to, as git marks its objects', function () {
    foreach (['left' => 'new', 'right' => 'old'] as $side => $text) {
        chmod($this->folders->write("{$side}/object", $text), 0444);
    }

    expect(($this->carry)('object')->problem)->toBeNull()
        ->and($this->folders->contents('right'))->toBe(['object' => 'new']);
});

it('keeps the extended attributes of a file', function () {
    $path = $this->folders->write('left/a.txt', 'one');
    [$set, $get] = PHP_OS_FAMILY === 'Darwin'
        ? [['xattr', '-w', 'user.note', 'mine', $path], ['xattr', '-p', 'user.note', ($this->at)('right/a.txt')]]
        : [['setfattr', '-n', 'user.note', '-v', 'mine', $path], ['getfattr', '--only-values', '-n', 'user.note', ($this->at)('right/a.txt')]];
    $run = function (array $command): ?string {
        exec(implode(' ', array_map(escapeshellarg(...), $command)).' 2>/dev/null', $lines, $status);

        return $status === 0 ? implode("\n", $lines) : null;
    };

    if (is_null($run($set))) {
        $this->markTestSkipped('The temporary folder keeps no extended attributes, or there is no command that sets them.');
    }

    ($this->carry)('a.txt');

    expect($run($get))->toBe('mine');
});

it('copies a link as a link, wherever it leads', function (string $target) {
    $this->folders->folder('left/real');
    $this->folders->link('left/link', $target);
    $outcome = ($this->carry)('link');

    expect($outcome->problem)->toBeNull()
        ->and(readlink(($this->at)('right/link')))->toBe($target)
        ->and(array_keys($this->folders->contents('right')))->toBe(['link']);
})->with(['real', 'nowhere', '../../outside', '/etc/hosts']);

it('replaces a link by a link and leaves what the old one led to', function () {
    $this->folders->write('other/kept.txt', 'kept');
    $this->folders->link('left/link', 'new');
    $this->folders->link('right/link', '../other/kept.txt');

    expect(($this->carry)('link')->problem)->toBeNull()
        ->and(readlink(($this->at)('right/link')))->toBe('new')
        ->and($this->folders->contents('other'))->toBe(['kept.txt' => 'kept']);
});

it('makes a folder, and is content with one that is there', function () {
    $this->folders->folder('left/src/empty');

    foreach ([1, 2] as $time) {
        expect(($this->carry)('src/empty'))->toEqual(Outcome::done());
    }

    expect($this->folders->contents('right'))->toBe(['src/' => '/', 'src/empty/' => '/']);
});

it('does not put a file in place of a folder, a folder in place of a file, or anything beneath a file', function () {
    $this->folders->write('left/build', 'a file');
    $this->folders->write('right/build/a', 'kept');
    $this->folders->write('left/docs/a', 'one');
    $this->folders->write('right/docs', 'a file');

    expect(($this->carry)('build', expectsNothing: true)->problem)->toBe('There is a folder of this name on the other side.')
        ->and(($this->carry)('docs', expectsNothing: true)->problem)->toBe('On the other side “docs” is not a folder.')
        ->and(($this->carry)('docs/a', expectsNothing: true)->problem)->toBe('On the other side “docs” is not a folder.')
        ->and($this->folders->contents('right'))->toBe(['build/' => '/', 'build/a' => 'kept', 'docs' => 'a file']);
});

it('writes through no link on the other side, and reads through none on this one', function () {
    $this->folders->write('other/a.txt', 'kept');
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->link('right/src', '../other');
    $this->folders->link('left/linked', '../other');
    $moveThrough = new Task(Action::MOVE, EntryKind::FILE, ($this->at)('left'), 'linked/a.txt', ($this->at)('right'), 'linked/a.txt', null, '.codecompare-test');

    expect(($this->carry)('src/a.txt', expectsNothing: true)->problem)->toBe('On the other side “src” is a link, and nothing is written through a link.')
        ->and(new Transfer($moveThrough)->carryOut()->problem)->toBe('“linked” is a link now, and nothing is read through a link.')
        ->and($this->folders->contents('other'))->toBe(['a.txt' => 'kept']);
});

it('goes to no path outside the two folders', function (string $path) {
    $this->folders->write('left/a.txt', 'one');
    $task = fn (string $from, string $to) => new Task(Action::MOVE, EntryKind::FILE, ($this->at)('left'), $from, ($this->at)('right'), $to, null, '.codecompare-test');

    foreach ([$task('a.txt', $path), $task($path, 'a.txt')] as $one) {
        expect(new Transfer($one)->carryOut()->problem)->toBe('This path leads out of the folder.');
    }

    expect(array_keys($this->folders->contents('.')))->toBe(['left/', 'left/a.txt', 'right/']);
})->with(['../b.txt', 'src/../../b.txt', '', '/b.txt', 'src//b.txt', './b.txt', "b\0.txt"]);

it('does not make a base folder that has gone', function () {
    $this->folders->write('left/a.txt', 'one');
    rmdir(($this->at)('right'));

    expect(($this->carry)('a.txt')->problem)->toBe('The folder on the other side does not exist any more.')
        ->and(file_exists(($this->at)('right')))->toBeFalse();
});

it('replaces nothing that was not there, or has changed, since the folders were read', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'two');
    $stale = $this->folders->task('a.txt');
    expect(($this->carry)('a.txt', expectsNothing: true)->problem)->toBe('A file has been put there since the folders were read.');

    $this->folders->write('right/a.txt', 'edited', 2_000_000);
    expect(new Transfer($stale)->carryOut()->problem)->toBe('The file on the other side has changed since the folders were read.')
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'edited']);
});

it('replaces nothing that is put there while it copies', function () {
    $this->folders->write('left/a.txt', 'one');
    $copy = ($this->disturbed)(fn () => $this->folders->write('right/a.txt', 'mine'));

    expect(new Transfer($this->folders->task('a.txt'), $copy)->carryOut()->problem)->toBe('A file has been put there since the folders were read.')
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'mine']);
});

it('reports a source that changes while it is copied, and keeps both files', function (Action $action, Closure $change) {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'old');
    $copy = ($this->disturbed)(fn (string $temporary) => $change(($this->at)('left/a.txt'), $temporary));

    expect(new Transfer($this->folders->task('a.txt', $action), $copy)->carryOut()->problem)->toBe('It changed while it was being copied.')
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'old'])
        ->and($this->folders->contents('left'))->toHaveKey('a.txt');
})->with([
    'copied, and written to' => [Action::COPY, fn (string $source) => file_put_contents($source, 'two and more')],
    'moved, and written to' => [Action::MOVE, fn (string $source) => file_put_contents($source, 'two and more')],
    'with the same size and time' => [Action::MOVE, function (string $source) {
        file_put_contents($source, 'two');
        touch($source, 1_000_000);
    }],
    'copied wrongly' => [Action::MOVE, fn (string $source, string $temporary) => file_put_contents($temporary, 'onX')],
]);

it('moves a file only once its copy has been checked', function () {
    $this->folders->write('left/a.txt', 'one', 1_234_567);

    expect(($this->carry)('a.txt', Action::MOVE))->toEqual(Outcome::done(3, 1_234_567))
        ->and($this->folders->contents('left'))->toBe([])
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'one']);
});

it('moves a link, and not what it leads to', function () {
    $this->folders->write('left/real/a.txt', 'one');
    $this->folders->link('left/link', 'real');

    expect(($this->carry)('link', Action::MOVE)->problem)->toBeNull()
        ->and($this->folders->contents('left'))->toBe(['real/' => '/', 'real/a.txt' => 'one'])
        ->and($this->folders->contents('right'))->toBe(['link' => '->real']);
});

it('never takes away a file that is the same one on both sides', function (Action $action) {
    $this->folders->write('left/a.txt', 'one');
    $entry = TwoFolders::entry(($this->at)('left/a.txt'));
    $task = new Task($action, EntryKind::FILE, ($this->at)('left'), 'a.txt', ($this->at)('left'), 'a.txt', $entry, '.codecompare-test');

    expect(new Transfer($task)->carryOut()->problem)->toBe('Both sides are the same file.')
        ->and($this->folders->contents('left'))->toBe(['a.txt' => 'one']);
})->with(Action::cases());

it('gives the system\'s reason when a file cannot be read or written', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('left/gone.txt', 'one');
    $gone = $this->folders->task('gone.txt');
    unlink(($this->at)('left/gone.txt'));
    expect(new Transfer($gone)->carryOut()->problem)->toBe('It is not there any more.');

    if (posix_geteuid() === 0) {
        return;
    }

    chmod(($this->at)('right'), 0555);
    expect(($this->carry)('a.txt')->problem)->toBe('It could not be copied: Permission denied.')
        ->and(($this->carry)('src')->problem)->toBe('The folder “src” could not be made on the other side: Permission denied.');

    chmod(($this->at)('right'), 0755);
    chmod(($this->at)('left/a.txt'), 0000);
    expect(($this->carry)('a.txt')->problem)->toBe('It could not be copied: Permission denied.')
        ->and($this->folders->contents('right'))->toBe([]);

    chmod(($this->at)('left/a.txt'), 0644);
    chmod(($this->at)('left'), 0555);
    $outcome = ($this->carry)('a.txt', Action::MOVE);
    chmod(($this->at)('left'), 0755);
    expect($outcome->problem)->toBe('It was copied, but could not be taken away from where it was: Permission denied.')
        ->and($this->folders->contents('left'))->toHaveKey('a.txt')
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'one']);
});

it('leaves the old file and no temporary one when the disk is full', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'old');
    $full = new class extends SystemCopy
    {
        public function copy(string $from, string $to, bool $isLink): void
        {
            file_put_contents($to, 'o');

            throw TransferFailed::because('It could not be copied', 'cp: /disk/a.txt: No space left on device');
        }
    };

    expect(new Transfer($this->folders->task('a.txt'), $full)->carryOut()->problem)->toBe('It could not be copied: No space left on device.')
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'old']);
});

it('copies nothing that has become something else', function () {
    $this->folders->write('left/a.txt', 'one');
    $task = $this->folders->task('a.txt');
    unlink(($this->at)('left/a.txt'));
    posix_mkfifo(($this->at)('left/a.txt'), 0644);

    expect(new Transfer($task)->carryOut()->problem)->toBe('It has become something else since the folders were read.');
});

it('copies names that a command could take for something else', function (string $name) {
    $this->folders->write("left/{$name}", 'one');

    expect(($this->carry)($name)->problem)->toBeNull()
        ->and($this->folders->contents('right'))->toBe([$name => 'one']);
})->with(['-rf', "it's; a \"name\"", "two\nlines", 'ünï çødé', '$HOME', ' ']);

it('takes a name that a pair has on the other side', function () {
    $this->folders->write('left/Readme.md', 'one');
    $task = new Task(Action::COPY, EntryKind::FILE, ($this->at)('left'), 'Readme.md', ($this->at)('right'), 'README.md', null, '.codecompare-test');

    expect(new Transfer($task)->carryOut()->problem)->toBeNull()
        ->and($this->folders->contents('right'))->toBe(['README.md' => 'one']);
});

it('can be handed to a worker and back', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'two');
    $task = $this->folders->task('a.txt');

    expect(unserialize(serialize($task)))->toEqual($task)
        ->and($task->replaces)->toBeInstanceOf(Entry::class)
        ->and(unserialize(serialize(Outcome::failed('No.')))->problem)->toBe('No.');
});

it('takes away what a worker that died had begun', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->write('right/src/.codecompare-test', 'o');
    $task = $this->folders->task('src/a.txt');
    $task->discard();
    $task->discard();

    expect($this->folders->contents('right'))->toBe(['src/' => '/']);
});

it('does not take a file away that changed right after it was copied', function (Closure $change) {
    $source = $this->folders->write('left/a.txt', 'one');
    $transfer = new Transfer($this->folders->task('a.txt'));
    $transfer->carryOut();
    $before = Closure::bind(fn () => $this->lookAtSource(), $transfer, Transfer::class)();
    $change($source, ($this->at)('right/a.txt'));
    clearstatcache();

    // What a move does last, with the change between the copy and that.
    expect(fn () => Closure::bind(fn () => $this->removeSource($before), $transfer, Transfer::class)())
        ->toThrow(TransferFailed::class, 'It changed right after it was copied, so it was not taken away from where it was.')
        ->and(file_exists($source))->toBeTrue();
})->with([
    'the file' => [fn (string $source, string $target) => file_put_contents($source, 'two')],
    'its copy' => [fn (string $source, string $target) => file_put_contents($target, 'onX')],
    'its copy is gone' => [fn (string $source, string $target) => unlink($target)],
]);
