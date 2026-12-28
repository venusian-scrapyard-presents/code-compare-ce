<?php

use App\Folders\Side;
use App\Sessions\FolderSettings;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\TextSettings;

it('knows its kind from what it was made for', function () {
    expect(Session::folders('/a', '/b')->kind())->toBe(SessionKind::FOLDERS)
        ->and(Session::folders('/a', '/b')->settings)->toEqual(new FolderSettings)
        ->and(Session::text('/a.txt', '/b.txt')->kind())->toBe(SessionKind::TEXT)
        ->and(Session::text('/a.txt', '/b.txt')->settings)->toEqual(new TextSettings);
});

it('takes a path with and without a closing slash as the same folder', function () {
    $session = Session::folders('/work/old/', '/');

    expect($session->left)->toBe('/work/old')
        ->and($session->right)->toBe('/')
        ->and($session->comparesLike(Session::folders('/work/old', '/')))->toBeTrue();
});

it('is the same comparison only for the same kind and paths in the same order', function () {
    $session = Session::folders('/a', '/b');

    expect($session->comparesLike(Session::folders('/b', '/a')))->toBeFalse()
        ->and($session->comparesLike(Session::text('/a', '/b')))->toBeFalse()
        ->and($session->comparesLike($session->opened()->with(name: 'Mine')))->toBeTrue();
});

it('is named after its two folders', function (string $left, string $right, string $title) {
    expect(Session::folders($left, $right)->title())->toBe($title);
})->with([
    'different names' => ['/work/old', '/work/new', 'old ↔ new'],
    'equal names add the parent' => ['/old/src', '/new/src', 'old/src ↔ new/src'],
    'equal names under equal parents add the nearest that differs' => ['/old/app/src', '/new/app/src', 'old/…/src ↔ new/…/src'],
    'one beneath the other' => ['/src', '/work/src', '/src ↔ work/src'],
    'the same folder twice' => ['/work/src', '/work/src', 'src ↔ src'],
    'the root' => ['/', '/work', '/ ↔ work'],
    'left only' => ['/work/old', '', 'old'],
    'right only' => ['', '/work/new', 'new'],
    'neither' => ['', '', 'Folder Compare'],
]);

it('has a key that tells it from another session, and not from itself opened again', function () {
    $session = Session::folders('/a', '/b');
    $keys = array_map(fn (Session $one) => $one->key(), [
        $session,
        Session::folders('/b', '/a'),
        Session::folders('/a', ''),
        Session::text('/a', '/b'),
        $session->with(name: 'Mine'),
    ]);

    expect(array_unique($keys))->toHaveCount(5)
        ->and($session->opened()->key())->toBe($session->key());
});

it('takes another path on one side and keeps the rest', function () {
    $session = Session::folders('/a', '/b')->with(name: 'Mine')->withPath(Side::RIGHT, '/c/');

    expect([$session->pathOn(Side::LEFT), $session->pathOn(Side::RIGHT), $session->name])->toBe(['/a', '/c', 'Mine'])
        ->and($session->withPath(Side::LEFT, '/d')->left)->toBe('/d');
});

it('knows when one side is inside the other', function (string $left, string $right, bool $nested) {
    expect(Session::folders($left, $right)->isNested())->toBe($nested);
})->with([
    'the right in the left' => ['/work', '/work/old/src', true],
    'the left in the right' => ['/work/old', '/work', true],
    'in the root' => ['/', '/work', true],
    'the same folder' => ['/work', '/work', false],
    'a name that begins the same' => ['/work', '/workshop', false],
    'one side only' => ['/work', '', false],
]);

it('is shown by its own name when it has one', function () {
    expect(Session::folders('/a', '/b')->with(name: 'Release check')->title())->toBe('Release check');
});

it('is complete once both sides are given', function () {
    expect(Session::folders('/a', '/b')->isComplete())->toBeTrue()
        ->and(Session::folders('/a', '')->isComplete())->toBeFalse()
        ->and(Session::folders('', '/b')->isComplete())->toBeFalse();
});

it('gives a copy with other settings, of its own kind only', function () {
    $session = Session::folders('/a', '/b');
    $settings = new FolderSettings;

    expect($session->with(settings: $settings)->settings)->toBe($settings)
        ->and(fn () => $session->with(settings: new TextSettings))->toThrow(InvalidArgumentException::class);
});
