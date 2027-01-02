<?php

use App\Window\WindowClipboard;
use App\Window\WindowTrash;
use Surface\Contracts\Toolkits\Clipboard;
use Surface\Contracts\Toolkits\Trash;
use Surface\Toolkits\Kit;
use Surface\Toolkits\Navigation\Navigator;

/*
 * The clipboard and the trash as the app reaches them through its window.
 */

beforeEach(function () {
    $this->hasWindow = true;
    $this->clipboard = Mockery::mock(Clipboard::class);
    $this->trash = Mockery::mock(Trash::class);
    $kit = Mockery::mock(Kit::class);
    $kit->shouldReceive('clipboard')->andReturn($this->clipboard);
    $kit->shouldReceive('trash')->andReturn($this->trash);
    $this->navigator = Mockery::mock(Navigator::class);
    $this->navigator->shouldReceive('attached')->andReturnUsing(fn () => $this->hasWindow);
    $this->navigator->shouldReceive('kit')->andReturn($kit);
});

it('writes to the clipboard and says whether it took the text', function (bool $took) {
    $this->clipboard->shouldReceive('writeText')->with('text')->andReturn($took);

    expect(new WindowClipboard($this->navigator)->write('text'))->toBe($took);
})->with([true, false]);

it('reads the clipboard, which may hold no text', function (?string $text) {
    $this->clipboard->shouldReceive('readText')->andReturn($text);

    expect(new WindowClipboard($this->navigator)->read())->toBe($text);
})->with(['text', null]);

it('puts a file in the trash, or says why not', function (?string $problem) {
    $this->trash->shouldReceive('available')->andReturn(true);
    $this->trash->shouldReceive('put')->with('/a.txt')->andReturn($problem);
    $trash = new WindowTrash($this->navigator);

    expect($trash->isThere())->toBeTrue()->and($trash->put('/a.txt'))->toBe($problem);
})->with(['done' => null, 'refused' => 'It is in use.']);

it('has neither without a window, and never says that a file is gone', function () {
    $this->hasWindow = false;
    $trash = new WindowTrash($this->navigator);
    $clipboard = new WindowClipboard($this->navigator);

    expect($trash->isThere())->toBeFalse()
        ->and($trash->put('/a.txt'))->toBe('There is no window, and so no trash to move it to.')
        ->and($clipboard->write('text'))->toBeFalse()
        ->and($clipboard->read())->toBeNull();
});
