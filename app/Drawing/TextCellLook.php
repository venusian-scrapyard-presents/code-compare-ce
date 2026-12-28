<?php

namespace App\Drawing;

use App\Text\Viewing\CopyMark;

/**
 * How one side of a row looks in the text view. Colours are by name.
 */
readonly class TextCellLook
{
    /**
     * @param  string|null  $text  The line's text, or null for a gap.
     * @param  string  $background  The colour of the row on this side.
     * @param  list<array{int, int, string}>  $marks  Stretches of the text with a colour of their own: where
     *                                                each starts and ends, in the order of the line.
     * @param  int|null  $number  The number of the line, counted from 1. Null when none is shown.
     * @param  Bracket|null  $bracket  Null when the row is no difference.
     * @param  array{float, float|null}|null  $selected  Where the selected part begins and ends, in points
     *                                                   from the start of the line. It goes on to the edge
     *                                                   when the end is null.
     * @param  float|null  $caret  Where the caret is, in points from the start of the line.
     * @param  string|null  $ending  The mark for the line's ending, when whitespace is shown.
     * @param  string|null  $endingColor  Its colour, when it is a difference.
     * @param  string|null  $change  The colour that says what editing did to the line. Null when nothing.
     * @param  CopyMark|null  $button  The button that copies from here to the other side.
     * @param  bool  $buttonIsOfSelection  Whether that button copies the selected rows, and not a section.
     */
    public function __construct(
        public ?string $text,
        public string $background = 'window',
        public array $marks = [],
        public ?int $number = null,
        public ?Bracket $bracket = null,
        public ?array $selected = null,
        public ?float $caret = null,
        public ?string $ending = null,
        public ?string $endingColor = null,
        public ?string $change = null,
        public ?CopyMark $button = null,
        public bool $buttonIsOfSelection = false,
    ) {}
}
