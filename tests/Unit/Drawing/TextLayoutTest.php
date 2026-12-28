<?php

use App\Drawing\TextLayout;
use App\Drawing\TextPart;
use App\Text\Side;

// Two panes of 500 points. With three digits of 4 points a gutter is 14 + 15 + 4 + 4 = 37 points wide.
beforeEach(function () {
    $this->layout = new TextLayout(1003.0, 300.0, digits: [3, 3], digitWidth: 4.0);
});

it('puts two panes side by side with the splitter between them', function () {
    expect($this->layout->pane(Side::LEFT)->width)->toBe(500.0)
        ->and($this->layout->divider()->x)->toBe(500.0)
        ->and($this->layout->divider()->width)->toBe(3.0)
        ->and($this->layout->pane(Side::RIGHT)->x)->toBe(503.0)
        ->and($this->layout->pane(Side::RIGHT)->width)->toBe(500.0)
        ->and($this->layout->text(Side::LEFT)->x)->toBe(37.0)
        ->and($this->layout->text(Side::RIGHT)->x)->toBe(540.0)
        ->and($this->layout->text(Side::RIGHT)->width)->toBe(463.0);
});

it('makes a gutter as wide as the numbers of its side, or narrow without them', function () {
    $layout = new TextLayout(1003.0, 300.0, digits: [1, 5], digitWidth: 4.2);
    expect($layout->gutterWidth(Side::LEFT))->toBe(30.0)
        ->and($layout->gutterWidth(Side::RIGHT))->toBe(46.0);

    expect(new TextLayout(1003.0, 300.0, digits: [5, 5], hasNumbers: false)->gutterWidth(Side::LEFT))->toBe(28.0);
});

it('says what is at a point', function (float $x, float $y, TextPart $part, Side $side, float $height, float $across) {
    $place = new TextLayout(1003.0, 300.0, top: 10.5, left: 100.0, digits: [3, 3], digitWidth: 4.0)->at($x, $y);

    expect([$place->part, $place->side, $place->height, $place->x])->toBe([$part, $side, $height, $across]);
})->with([
    'the left text' => [47.0, 30.0, TextPart::TEXT, Side::LEFT, 12.5, 110.0],
    'the left gutter' => [36.0, 0.0, TextPart::GUTTER, Side::LEFT, 10.5, 99.0],
    'the splitter' => [501.0, 0.0, TextPart::SPLITTER, Side::LEFT, 10.5, 564.0],
    'the right gutter' => [510.0, 15.0, TextPart::GUTTER, Side::RIGHT, 11.5, 70.0],
    'the right text' => [600.0, 15.0, TextPart::TEXT, Side::RIGHT, 11.5, 160.0],
    'above the canvas' => [600.0, -30.0, TextPart::TEXT, Side::RIGHT, 8.5, 160.0],
]);

it('draws the row that is scrolled half away half above the top', function () {
    $layout = new TextLayout(1003.0, 300.0, top: 10.5);

    expect($layout->y(10.0))->toBe(-8.0)
        ->and($layout->y(11.0))->toBe(8.0)
        ->and($layout->seen())->toBe(20.0);
});

it('shares the width out as the splitter is dragged, and keeps both panes in sight', function () {
    expect($this->layout->shareAt(300.0))->toBe(300)
        ->and($this->layout->shareAt(-50.0))->toBe(80)
        ->and($this->layout->shareAt(5000.0))->toBe(920);

    $layout = new TextLayout(1003.0, 300.0, share: 300);
    expect($layout->leftWidth)->toBe(300.0)
        ->and($layout->seenAcross())->toBe($layout->text(Side::LEFT)->width);

    // The panes keep their proportions in a window of another width, as far as there is room.
    expect(new TextLayout(503.0, 300.0, share: 300)->leftWidth)->toBe(150.0)
        ->and(new TextLayout(203.0, 300.0, share: 300)->leftWidth)->toBe(80.0)
        ->and(new TextLayout(103.0, 300.0, share: 300)->leftWidth)->toBe(50.0)
        ->and(new TextLayout(0.0, 0.0)->leftWidth)->toBe(0.0);
});

it('pulls the text along while a drag is held past an edge, faster the further out', function () {
    $inText = $this->layout->at(600.0, 100.0);
    $inGutter = $this->layout->at(510.0, 100.0);

    // Inside what shows nothing moves.
    expect($this->layout->pull($inText, 700.0, 150.0))->toBe([0.0, 0.0]);

    // Below the canvas the rows go down, and above it up: half a row, and one more for every 30 points.
    expect($this->layout->pull($inText, 700.0, 330.0))->toBe([1.5, 0.0])
        ->and($this->layout->pull($inText, 700.0, -60.0))->toBe([-2.5, 0.0]);

    // Past the right edge of the side's text the columns go right, and left of where its text begins left.
    expect($this->layout->pull($inText, 1033.0, 150.0))->toBe([0.0, 1.5])
        ->and($this->layout->pull($inText, 510.0, 150.0))->toBe([0.0, -1.5]);

    // A drag that began in the gutter selects rows: it is never pulled sideways.
    expect($inGutter->part)->toBe(TextPart::GUTTER)
        ->and($this->layout->pull($inGutter, 1033.0, 330.0))->toBe([1.5, 0.0]);
});
