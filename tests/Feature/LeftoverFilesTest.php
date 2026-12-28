<?php

use App\Folders\Leftovers;
use App\Folders\TemporaryName;
use App\Gigs\ReadFolder;
use Tests\Fixtures\TwoFolders;

/*
 * The app's leftover temporary files as the gig that reads a folder in a worker treats them, on real files.
 */

beforeEach(function () {
    $this->folders = new TwoFolders;
});

afterEach(function () {
    $this->folders->remove();
});

it('reads a folder without the app\'s temporary files, and leaves a fresh one alone', function () {
    $this->folders->write('left/a.txt', 'one');
    $temporary = $this->folders->write('left/'.TemporaryName::make(), 'o');

    $listing = new ReadFolder($this->folders->at('left'))->handle();

    expect(array_column($listing->entries, 'name'))->toBe(['a.txt'])
        ->and(file_get_contents($temporary))->toBe('o');
});

it('removes the stale ones of a folder as it reads it', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('left/.codecompare-notes', 'mine');
    $this->folders->write('left/'.TemporaryName::make(), 'o');

    // As a worker is handed it, and with a time that even a file changed in this very second is past.
    $gig = unserialize(serialize(new ReadFolder($this->folders->at('left'), leftovers: new Leftovers(staleAfter: -1))));
    $listing = $gig->handle();

    expect(array_column($listing->entries, 'name'))->toBe(['.codecompare-notes', 'a.txt'])
        ->and($this->folders->contents('left'))->toBe(['.codecompare-notes' => 'mine', 'a.txt' => 'one']);
});
