<?php

use App\Folders\Alterations\Making;
use App\Folders\Alterations\Permitting;
use App\Folders\Alterations\Renaming;
use App\Folders\Alterations\Stamping;
use App\Folders\EntryKind;
use Tests\Fixtures\TwoFolders;

beforeEach(function () {
    $this->folders = new TwoFolders;
    $this->base = $this->folders->at('left');
    $this->mode = function (string $name): int {
        clearstatcache();

        return fileperms($this->folders->at("left/{$name}")) & 0777;
    };
});

afterEach(fn () => $this->folders->remove());

it('renames a file, a folder with what is in it, and a link itself', function () {
    $this->folders->write('left/src/a.txt', 'one');
    $this->folders->link('left/link', 'src/a.txt');

    expect(new Renaming($this->base, 'src/a.txt', EntryKind::FILE, 'b.txt')->carryOut()->problem)->toBeNull()
        ->and(new Renaming($this->base, 'src', EntryKind::FOLDER, 'lib')->carryOut()->problem)->toBeNull()
        ->and(new Renaming($this->base, 'link', EntryKind::LINK, 'other')->carryOut()->problem)->toBeNull()
        ->and($this->folders->contents('left'))->toBe(['lib/' => '/', 'lib/b.txt' => 'one', 'other' => '->src/a.txt']);
});

it('renames to the same name in other letters', function () {
    $this->folders->write('left/readme', 'one');
    new Renaming($this->base, 'readme', EntryKind::FILE, 'README')->carryOut();

    expect($this->folders->contents('left'))->toBe(['README' => 'one']);
});

it('never replaces what has the name already', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/b.txt', 'two');

    expect(new Renaming($this->base, 'a.txt', EntryKind::FILE, 'b.txt')->carryOut()->problem)->toBe('There is something named “b.txt” already.')
        ->and($this->folders->contents('left'))->toBe(['a.txt' => 'one', 'b.txt' => 'two']);
});

it('does nothing to what has gone, has become something else, or is out of the folder', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/mine.txt', 'mine');

    expect(new Renaming($this->base, 'gone', EntryKind::FILE, 'b')->carryOut()->problem)->toBe('It is not there any more.')
        ->and(new Renaming($this->base, 'a.txt', EntryKind::FOLDER, 'b')->carryOut()->problem)->toContain('has become something else')
        ->and(new Renaming($this->base, '../right/mine.txt', EntryKind::FILE, 'b')->carryOut()->problem)->toContain('leads out')
        ->and(new Renaming($this->base, 'a.txt', EntryKind::FILE, '../right/b')->carryOut()->problem)->not->toBeNull()
        ->and(new Renaming($this->base, 'a.txt', EntryKind::FILE, 'b/c')->carryOut()->problem)->toContain('cannot have a “/”')
        ->and($this->folders->contents('right'))->toBe(['mine.txt' => 'mine']);
});

it('reaches nothing through a folder that is a link now', function () {
    $this->folders->write('right/a.txt', 'mine');
    $this->folders->link('left/src', $this->folders->at('right'));

    expect(new Renaming($this->base, 'src/a.txt', EntryKind::FILE, 'b.txt')->carryOut()->problem)->toContain('is a link now')
        ->and($this->folders->contents('right'))->toBe(['a.txt' => 'mine']);
});

it('allows and forbids what it is told, and leaves the rest as it is', function () {
    chmod($this->folders->write('left/a.sh', 'one'), 0644);
    new Permitting($this->base, 'a.sh', EntryKind::FILE, 0110, 0004)->carryOut();

    expect(($this->mode)('a.sh'))->toBe(0750);
});

it('gives a file another time and touches nothing else of it', function () {
    $path = $this->folders->write('left/a.txt', 'one');
    new Stamping($this->base, 'a.txt', EntryKind::FILE, 1_234_567)->carryOut();
    clearstatcache();

    expect(filemtime($path))->toBe(1_234_567)->and(file_get_contents($path))->toBe('one');
});

it('changes neither a link nor what it leads to', function () {
    $path = $this->folders->write('left/a.txt', 'one', 1000);
    chmod($path, 0600);
    $this->folders->link('left/link', 'a.txt');

    expect(new Permitting($this->base, 'link', EntryKind::LINK, 0044, 0)->carryOut()->problem)->toContain('A link has no permissions')
        ->and(new Stamping($this->base, 'link', EntryKind::LINK, 5000)->carryOut()->problem)->toContain('A link has no time')
        ->and(($this->mode)('a.txt'))->toBe(0600)
        ->and(filemtime($path))->toBe(1000);
});

it('makes a folder, and says so when its name is taken', function () {
    $this->folders->write('left/src/a.txt', 'one');

    expect(new Making($this->base, 'src/new')->carryOut()->problem)->toBeNull()
        ->and(new Making($this->base, 'src/new')->carryOut()->problem)->toBe('There is something of this name already.')
        ->and(new Making($this->base, 'src/a.txt')->carryOut()->problem)->toBe('There is something of this name already.')
        ->and(new Making($this->base, 'gone/new')->carryOut()->problem)->toContain('not there any more')
        ->and(is_dir($this->folders->at('left/src/new')))->toBeTrue();
});

it('is plain data that a worker can be handed', function () {
    $renaming = new Renaming($this->base, 'a', EntryKind::FILE, 'b');

    expect(unserialize(serialize($renaming)))->toEqual($renaming);
});
