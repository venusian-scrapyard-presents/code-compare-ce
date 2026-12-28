<?php

use App\Folders\Transfers\FolderRemoval;
use App\Folders\Transfers\Place;
use Tests\Fixtures\TwoFolders;

beforeEach(function () {
    $this->folders = new TwoFolders;
    $this->remove = fn (string ...$folders): array => new FolderRemoval($this->folders->at('left'), $folders)->carryOut();
});

afterEach(fn () => $this->folders->remove());

it('removes folders that are empty, the deepest first', function () {
    $this->folders->folder('left/src/deep/deeper');
    $this->folders->folder('left/other');

    expect(($this->remove)('src', 'src/deep', 'src/deep/deeper'))->toBe([])
        ->and($this->folders->contents('left'))->toBe(['other/' => '/']);
});

it('leaves a folder that still holds anything, and those above it, without a word', function () {
    $this->folders->write('left/src/deep/.DS_Store', 'x');
    $this->folders->folder('left/src/empty');

    expect(($this->remove)('src', 'src/deep', 'src/empty'))->toBe([])
        ->and(array_keys($this->folders->contents('left')))->toBe(['src/', 'src/deep/', 'src/deep/.DS_Store']);
});

it('removes nothing through a link, no link, and nothing that is not a folder', function () {
    $this->folders->folder('other/empty');
    $this->folders->link('left/linked', '../other');
    $this->folders->link('left/link', 'nowhere');
    $this->folders->write('left/file', 'one');

    expect(($this->remove)('linked/empty', 'linked', 'link', 'file', '../other/empty', 'gone'))->toBe([])
        ->and(array_keys($this->folders->contents('.')))->toBe(['left/', 'left/file', 'left/link', 'left/linked', 'other/', 'other/empty/', 'right/']);
});

it('says why a folder could not be removed', function () {
    if (posix_geteuid() === 0) {
        expect(($this->remove)('gone'))->toBe([]);

        return;
    }

    $this->folders->folder('left/src/empty');
    chmod($this->folders->at('left/src'), 0555);

    expect(($this->remove)('src/empty'))->toBe(['src/empty' => 'What was in it was moved, but the folder could not be taken away: Permission denied.']);
});

it('knows folders that are one and the same or inside each other, by whatever name', function () {
    $this->folders->folder('left/src/deep');
    $this->folders->folder('left2');
    $this->folders->link('alias', 'left/src');
    $at = $this->folders->at(...);

    expect(Place::overlap($at('left'), $at('left')))->toBeTrue()
        ->and(Place::overlap($at('left'), $at('left/src/deep')))->toBeTrue()
        ->and(Place::overlap($at('alias'), $at('left')))->toBeTrue()
        ->and(Place::overlap($at('left'), $at('right')))->toBeFalse()
        ->and(Place::overlap($at('left'), $at('left2')))->toBeFalse()
        ->and(Place::overlap($at('left'), $at('gone')))->toBeFalse();
});
