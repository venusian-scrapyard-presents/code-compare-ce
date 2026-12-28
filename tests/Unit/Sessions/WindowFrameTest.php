<?php

use App\Sessions\WindowFrame;

it('refuses a frame without an area', function () {
    expect(fn () => new WindowFrame(0, 0, 0, 100))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new WindowFrame(0, 0, 100, 0))->toThrow(InvalidArgumentException::class);
});
