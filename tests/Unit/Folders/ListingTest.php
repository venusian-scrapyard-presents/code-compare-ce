<?php

use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\Listing;
use App\Folders\ReadError;
use App\Folders\Settings;
use Tests\Fixtures\FolderFixture;

beforeEach(function () {
    $this->folder = new FolderFixture;
});

afterEach(function () {
    $this->folder->remove();
});

function entryNamed(Listing $listing, string $name): ?Entry
{
    return array_find($listing->entries, fn (Entry $entry) => $entry->name === $name);
}

it('reads the direct children of a folder and nothing beneath them', function () {
    $this->folder->file('b.txt', 12, 1_700_000_000);
    $this->folder->file('a/deep.txt', 5);
    $this->folder->folder('empty');

    $listing = Listing::read($this->folder->path);

    expect($listing->error)->toBeNull()
        ->and(array_column($listing->entries, 'name'))->toBe(['a', 'b.txt', 'empty'])
        ->and(entryNamed($listing, 'b.txt'))->toEqual(new Entry('b.txt', EntryKind::FILE, 12, 1_700_000_000))
        ->and(entryNamed($listing, 'a')->kind)->toBe(EntryKind::FOLDER)
        ->and(entryNamed($listing, 'a')->size)->toBeNull();
});

it('lists hidden files and folders that look like files', function () {
    $this->folder->file('.env', 1);
    $this->folder->folder('Tool.app');

    $listing = Listing::read($this->folder->path);

    expect(entryNamed($listing, '.env')->kind)->toBe(EntryKind::FILE)
        ->and(entryNamed($listing, 'Tool.app')->kind)->toBe(EntryKind::FOLDER);
});

it('lists a link as a link, with its target, even when the target is missing', function () {
    $this->folder->folder('real');
    $this->folder->link('to-folder', 'real');
    $this->folder->link('to-nothing', 'gone');

    $listing = Listing::read($this->folder->path);

    expect(entryNamed($listing, 'to-folder')->kind)->toBe(EntryKind::LINK)
        ->and(entryNamed($listing, 'to-folder')->target)->toBe('real')
        ->and(entryNamed($listing, 'to-nothing')->kind)->toBe(EntryKind::LINK)
        ->and(entryNamed($listing, 'to-nothing')->error)->toBeNull();
});

it('gives a followed link the kind, size and time of its target', function () {
    $this->folder->file('real/file.txt', 9, 1_600_000_000);
    $this->folder->link('to-folder', 'real');
    $this->folder->link('to-file', 'real/file.txt');
    $this->folder->link('to-nothing', 'gone');

    $listing = Listing::read($this->folder->path, new Settings(followLinks: true));

    expect(entryNamed($listing, 'to-folder')->kind)->toBe(EntryKind::FOLDER)
        ->and(entryNamed($listing, 'to-folder')->error)->toBeNull()
        ->and(entryNamed($listing, 'to-file'))->toEqual(new Entry('to-file', EntryKind::FILE, 9, 1_600_000_000, 'real/file.txt'))
        ->and(entryNamed($listing, 'to-nothing')->error)->toBe(ReadError::TARGET_NOT_FOUND);
});

it('reports a followed link that leads back to a folder it is inside', function () {
    $this->folder->link('a/to-b', '../b');
    $this->folder->link('b/to-a', '../a');
    $following = new Settings(followLinks: true);

    $direct = Listing::read($this->folder->at('a'), $following);
    $throughLink = Listing::read($this->folder->at('a/to-b'), $following);

    expect(entryNamed($direct, 'to-b')->error)->toBeNull()
        ->and(entryNamed($throughLink, 'to-a')->error)->toBe(ReadError::LEADS_BACK);
});

it('says why a folder could not be read', function () {
    $this->folder->file('file.txt');

    expect(Listing::read($this->folder->at('gone'))->error)->toBe(ReadError::NOT_FOUND)
        ->and(Listing::read($this->folder->at('file.txt'))->error)->toBe(ReadError::NOT_A_FOLDER);
});

it('reports a folder it has no permission to open, instead of an empty one', function (int $mode) {
    $this->folder->file('locked/inside.txt');
    chmod($this->folder->at('locked'), $mode);
    clearstatcache();
    $open = is_readable($this->folder->at('locked')) && is_executable($this->folder->at('locked'));

    $listing = Listing::read($this->folder->at('locked'));

    expect($listing->error)->toBe($open ? null : ReadError::NOT_READABLE)
        ->and($listing->entries)->toHaveCount($open ? 1 : 0);
})->with(['no access' => 0000, 'names only' => 0444]);

it('takes case sensitivity from the volume', function () {
    $sensitive = $this->folder->volumeIsCaseSensitive();
    $this->folder->file('Readme.md');

    expect(Listing::read($this->folder->path)->caseSensitive)->toBe($sensitive);
});

it('survives the trip to a worker and back', function () {
    $this->folder->file('a.txt', 3, 1_700_000_000);
    $this->folder->link('link', 'a.txt');

    $listing = Listing::read($this->folder->path);

    expect(unserialize(serialize($listing)))->toEqual($listing);
});

it('sees a change made after an earlier reading', function () {
    $this->folder->file('a.txt', 3, 1_700_000_000);
    Listing::read($this->folder->path);
    $this->folder->file('a.txt', 4, 1_700_000_100);

    expect(entryNamed(Listing::read($this->folder->path), 'a.txt'))
        ->toEqual(new Entry('a.txt', EntryKind::FILE, 4, 1_700_000_100));
});
