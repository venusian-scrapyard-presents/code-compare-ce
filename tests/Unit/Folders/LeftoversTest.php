<?php

use App\Folders\Filters;
use App\Folders\Leftovers;
use App\Folders\Listing;
use App\Folders\NameFilter;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\TemporaryName;
use Tests\Fixtures\MemoryFolders;
use Tests\Fixtures\TwoFolders;

beforeEach(function () {
    $this->folders = new TwoFolders;

    // What a listing of the left folder gives when every temporary file is stale, even one that changed in
    // this very second.
    $this->listedWhenAllAreStale = function (): array {
        $listing = Listing::read($this->folders->at('left'), leftovers: new Leftovers(staleAfter: -1));

        return [$listing->error, array_column($listing->entries, 'name')];
    };
});

afterEach(function () {
    $this->folders->remove();
});

/**
 * The status of something with a mode that last changed at a time.
 *
 * @return array<string, int>
 */
function leftoverStatus(int $mode, int $changed): array
{
    return ['mode' => $mode, 'ctime' => $changed, 'mtime' => 0];
}

it('leaves the app\'s temporary files out of a listing, and a fresh one where it is', function () {
    $this->folders->write('left/a.txt', 'one');
    $temporary = $this->folders->write('left/'.TemporaryName::make(), 'o');

    $listing = Listing::read($this->folders->at('left'));

    expect($listing->error)->toBeNull()
        ->and(array_column($listing->entries, 'name'))->toBe(['a.txt'])
        ->and(file_get_contents($temporary))->toBe('o');
});

it('removes one that has not changed for longer than the given time', function () {
    $this->folders->write('left/a.txt', 'one');
    $temporary = $this->folders->write('left/'.TemporaryName::make(), 'o');

    while (time() <= lstat($temporary)['ctime']) {
        usleep(20_000);
    }

    $listing = Listing::read($this->folders->at('left'), leftovers: new Leftovers(staleAfter: 0));

    expect($listing->error)->toBeNull()
        ->and(array_column($listing->entries, 'name'))->toBe(['a.txt'])
        ->and($this->folders->contents('left'))->toBe(['a.txt' => 'one']);
});

it('takes one for stale after an hour, unless it is given another time', function () {
    $file = fn (int $age) => leftoverStatus(0100644, 1_000_000 - $age);

    expect(new Leftovers)->staleAfter->toBe(3600)
        ->and(new Leftovers()->isStale($file(3600), 1_000_000))->toBeFalse()
        ->and(new Leftovers()->isStale($file(3601), 1_000_000))->toBeTrue()
        ->and(new Leftovers(staleAfter: 60)->isStale($file(60), 1_000_000))->toBeFalse()
        ->and(new Leftovers(staleAfter: 60)->isStale($file(61), 1_000_000))->toBeTrue();
});

it('goes by when a file last changed, not by the time it carries from its source', function () {
    $temporary = $this->folders->write('left/'.TemporaryName::make(), 'o', modified: time() - 2 * 3600);

    $listing = Listing::read($this->folders->at('left'));

    expect($listing->entries)->toBe([])
        ->and(filemtime($temporary))->toBeLessThan(time() - 3600)
        ->and(file_get_contents($temporary))->toBe('o')
        ->and(new Leftovers()->isStale(['mode' => 0100644, 'ctime' => 1_000_000, 'mtime' => 1], 1_000_000))->toBeFalse();
});

it('takes nothing but a regular file for stale', function (int $mode) {
    expect(new Leftovers(staleAfter: 0)->isStale(leftoverStatus($mode, 0), 1_000_000))->toBeFalse();
})->with(['a link' => 0120755, 'a folder' => 040755, 'a pipe' => 010644]);

it('leaves out a link of such a name without removing it or what it leads to', function () {
    $this->folders->write('left/a.txt', 'one');
    $link = $this->folders->link('left/'.TemporaryName::make(), 'a.txt');

    expect(($this->listedWhenAllAreStale)())->toBe([null, ['a.txt']])
        ->and(readlink($link))->toBe('a.txt')
        ->and(file_get_contents($this->folders->at('left/a.txt')))->toBe('one');
});

it('lists a folder of such a name, which the app never makes, and keeps what is in it', function () {
    $name = TemporaryName::make();
    $inside = $this->folders->write("left/{$name}/".TemporaryName::make(), 'o');
    $this->folders->write("left/{$name}/a.txt", 'one');

    expect(($this->listedWhenAllAreStale)())->toBe([null, [$name]])
        ->and(file_get_contents($inside))->toBe('o');
});

it('lists a file of the user\'s whose name only resembles one, and never removes it', function (string $name) {
    $path = $this->folders->write("left/{$name}", 'mine');

    expect(($this->listedWhenAllAreStale)())->toBe([null, [$name]])
        ->and(file_get_contents($path))->toBe('mine');
})->with(['.codecompare-notes', '.codecompare-0123', 'x.codecompare-0123456789abcdef', '.codecompare-0123456789ABCDEF']);

it('leaves a stale one it cannot remove, and lists the folder as if it had', function () {
    $this->folders->write('left/a.txt', 'one');
    $temporary = $this->folders->write('left/'.TemporaryName::make(), 'o');
    chmod($this->folders->at('left'), 0555);
    clearstatcache();
    $canRemove = is_writable($this->folders->at('left'));

    expect(($this->listedWhenAllAreStale)())->toBe([null, ['a.txt']])
        ->and(file_exists($temporary))->toBe(! $canRemove);
});

it('neither pairs them nor counts them in a comparison', function () {
    $this->folders->write('left/a.txt', 'one');
    $this->folders->write('right/a.txt', 'one');
    $this->folders->write('left/'.TemporaryName::make(), 'left over');
    $this->folders->write('right/'.TemporaryName::make(), 'o');
    $this->folders->write('right/src/'.TemporaryName::make(), 'o');
    $this->folders->folder('left/src');

    $tree = $this->folders->tree();
    $tree->openAll();

    expect(MemoryFolders::shown($tree))->toBe(['src', 'a.txt'])
        ->and($tree->root->statuses())->toBe([Status::SAME])
        ->and($tree->root->count(Status::SAME))->toBe(2)
        ->and([$tree->root->size(Side::LEFT), $tree->root->size(Side::RIGHT)])->toBe([3, 3]);
});

it('does not bring them back for a name filter that names them', function (Closure $masks) {
    $temporary = TemporaryName::make();
    $this->folders->write("left/{$temporary}", 'o');
    $this->folders->write('left/.codecompare-notes', 'mine');
    $this->folders->write('left/a.txt', 'one');

    $tree = $this->folders->tree(filters: new Filters(names: NameFilter::ofTyped($masks($temporary))));

    expect(MemoryFolders::shown($tree))->toBe(['.codecompare-notes'])
        ->and($tree->root->count(Status::LEFT_ORPHAN))->toBe(1);
})->with([
    'by its whole name' => [fn (string $temporary) => "{$temporary};.codecompare-notes"],
    'by a mask' => [fn () => '.codecompare-*'],
]);
