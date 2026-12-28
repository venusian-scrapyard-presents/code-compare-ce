<?php

use App\Sessions\WindowFrame;

it('opens at 1200 by 800 in the middle of the display the first time', function () {
    expect(WindowFrame::firstOn(new WindowFrame(0, 0, 1600, 1000)))->toEqual(new WindowFrame(200, 100, 1200, 800));
});

it('opens no larger than a small display the first time', function () {
    expect(WindowFrame::firstOn(new WindowFrame(100, 50, 1000, 900)))->toEqual(new WindowFrame(100, 100, 1000, 800));
});

it('stays where it was when that is within a display', function () {
    $frame = new WindowFrame(1700, 10, 800, 600);

    expect($frame->within([new WindowFrame(0, 0, 1600, 1000), new WindowFrame(1600, 0, 1600, 1000)]))->toEqual($frame);
});

it('is moved, and made no larger than the display, to lie within one', function (WindowFrame $frame, WindowFrame $moved) {
    $displays = [new WindowFrame(0, 0, 1600, 1000), new WindowFrame(1600, 0, 1200, 800)];

    expect($frame->within($displays))->toEqual($moved);
})->with([
    'over the left edge' => [new WindowFrame(-100, 20, 800, 600), new WindowFrame(0, 20, 800, 600)],
    'over the bottom right corner' => [new WindowFrame(2500, 700, 800, 600), new WindowFrame(2000, 200, 800, 600)],
    'across two, to the one that shows more of it' => [new WindowFrame(1500, 0, 800, 600), new WindowFrame(1600, 0, 800, 600)],
    'larger than the display' => [new WindowFrame(-10, -10, 1700, 1200), new WindowFrame(0, 0, 1600, 1000)],
    'on a display that is gone' => [new WindowFrame(5000, 5000, 800, 600), new WindowFrame(800, 400, 800, 600)],
]);

it('stays where it was when no display is known', function () {
    expect((new WindowFrame(5, 5, 800, 600))->within([]))->toEqual(new WindowFrame(5, 5, 800, 600));
});

it('refuses a frame without an area', function () {
    new WindowFrame(0, 0, 0, 600);
})->throws(InvalidArgumentException::class);
