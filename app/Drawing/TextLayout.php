<?php

namespace App\Drawing;

use App\Text\Side;
use Surface\Contracts\Drawing\Commands\Rect;

/**
 * Where everything in the text view is: two panes with the splitter between them, each with its gutter on
 * the left of its lines. In points from the upper-left corner.
 */
readonly class TextLayout
{
    /** How wide the left pane is. */
    public float $leftWidth;

    /**
     * @param  int  $share  The left pane's share of the width, in thousandths.
     * @param  float  $top  What is scrolled away at the top, counted in rows.
     * @param  float  $left  What is scrolled away of every line at its start, in points.
     * @param  array{int, int}  $digits  How many digits the highest line number of each side has.
     * @param  bool  $hasNumbers  Whether the gutters show line numbers.
     * @param  float  $digitWidth  How wide a digit of a line number is.
     * @param  float  $buttons  How wide the part of the gutter is that the brackets are in, with room for
     *                          a button beside them.
     * @param  float  $change  How wide the part is that shows what editing did to a line.
     * @param  float  $strip  How wide the blank strip next to the text is.
     */
    public function __construct(
        public float $width,
        public float $height,
        public int $share = 500,
        public float $top = 0.0,
        public float $left = 0.0,
        public array $digits = [1, 1],
        public bool $hasNumbers = true,
        public float $rowHeight = 15.0,
        public float $barHeight = 8.0,
        public float $digitWidth = 4.2,
        public float $splitter = 3.0,
        public float $buttons = 14.0,
        public float $change = 4.0,
        public float $strip = 4.0,
        public float $least = 80.0,
    ) {
        $room = max(0.0, $width - $splitter);
        $most = max(min($least, $room / 2), $room - $least);
        $this->leftWidth = round(min($most, max(min($least, $room / 2), $room * $share / 1000)));
    }

    /**
     * How much of the list fits, in rows.
     */
    public function seen(): float
    {
        return max(0.0, $this->height / $this->rowHeight);
    }

    /**
     * How much of a line fits in the narrower pane, in points.
     */
    public function seenAcross(): float
    {
        return max(0.0, min($this->text(Side::LEFT)->width, $this->text(Side::RIGHT)->width));
    }

    /**
     * How far down something in the list is drawn, from how far down the list it is in rows.
     */
    public function y(float $height): float
    {
        return round(($height - $this->top) * $this->rowHeight);
    }

    /**
     * A side's whole pane.
     */
    public function pane(Side $side): Rect
    {
        return $side === Side::LEFT
            ? new Rect(0.0, 0.0, $this->leftWidth, $this->height)
            : new Rect($this->leftWidth + $this->splitter, 0.0, max(0.0, $this->width - $this->leftWidth - $this->splitter), $this->height);
    }

    /**
     * Where a side's lines are.
     */
    public function text(Side $side): Rect
    {
        $pane = $this->pane($side);
        $gutter = min($pane->width, $this->gutterWidth($side));

        return new Rect($pane->x + $gutter, 0.0, $pane->width - $gutter, $this->height);
    }

    public function gutterWidth(Side $side): float
    {
        return $this->buttons + $this->numberWidth($side) + $this->change + $this->strip;
    }

    /**
     * Where the right edge of a side's line numbers is.
     */
    public function numberEnd(Side $side): float
    {
        return $this->pane($side)->x + $this->buttons + $this->numberWidth($side) - 2.0;
    }

    /**
     * Where the part begins that shows what editing did to a line.
     */
    public function changeStart(Side $side): float
    {
        return $this->pane($side)->x + $this->buttons + $this->numberWidth($side);
    }

    /**
     * The strip that is dragged to share the width out.
     */
    public function divider(): Rect
    {
        return new Rect($this->leftWidth, 0.0, $this->splitter, $this->height);
    }

    /**
     * The left pane's share of the width with the splitter at a place.
     */
    public function shareAt(float $x): int
    {
        $room = max(1.0, $this->width - $this->splitter);
        $x = min(max($this->least, $x), max($this->least, $room - $this->least));

        return (int) round(min($room, $x) * 1000 / $room);
    }

    /**
     * What is at a point.
     */
    public function at(float $x, float $y): TextPlace
    {
        // The strip is narrow, so a point beside it is taken for it.
        $isOnSplitter = $x >= $this->leftWidth - 1.0 && $x < $this->leftWidth + $this->splitter + 1.0;
        $side = $isOnSplitter || $x < $this->leftWidth ? Side::LEFT : Side::RIGHT;

        return new TextPlace(
            match (true) {
                $isOnSplitter => TextPart::SPLITTER,
                $x < $this->text($side)->x => TextPart::GUTTER,
                default => TextPart::TEXT,
            },
            $side,
            $this->top + $y / $this->rowHeight,
            $this->across($side, $x),
            ! $isOnSplitter && $x < $this->pane($side)->x + $this->buttons - 3.0,
        );
    }

    /**
     * How far from the start of a side's lines a point is, whichever part of the view it is in.
     */
    public function across(Side $side, float $x): float
    {
        return $x - $this->text($side)->x + $this->left;
    }

    /**
     * How wide the line numbers are with the space around them.
     */
    private function numberWidth(Side $side): float
    {
        return $this->hasNumbers
            ? 1.0 + ceil($this->digits[$side === Side::LEFT ? 0 : 1] * $this->digitWidth) + 2.0
            : 6.0;
    }

    /**
     * How fast the text moves while a drag is held past an edge of what shows, faster the further out the
     * pointer is: the rows to scroll by at a time, and the columns across. Nothing while the pointer is inside.
     * A drag that began in the gutter selects rows, and does not move the text sideways.
     *
     * @param  TextPlace  $grip  Where the button went down.
     * @return array{float, float}
     */
    public function pull(TextPlace $grip, float $x, float $y): array
    {
        $text = $this->text($grip->side);
        $past = fn (float $at, float $from, float $to) => $at < $from ? $at - $from : max(0.0, $at - $to);
        $step = fn (float $distance) => $distance === 0.0 ? 0.0 : ($distance <=> 0.0) * (0.5 + abs($distance) / 30.0);

        return [
            $step($past($y, 0.0, $this->height)),
            $grip->part === TextPart::GUTTER ? 0.0 : $step($past($x, $text->x, $text->x + $text->width)),
        ];
    }
}
