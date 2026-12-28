<?php

namespace App\Text;

/**
 * One line of a file: its text, in UTF-8, and its ending.
 *
 * A position in a line is a byte offset into its text, counted from 0, and always stands at the
 * start of a character or at the end of the text. A character is one Unicode code point.
 */
readonly class Line
{
    public function __construct(
        public string $text,
        public LineEnding $ending = LineEnding::NONE,
    ) {}

    /**
     * Whether another line has the very same text and ending.
     */
    public function equals(self $other): bool
    {
        return $this->text === $other->text && $this->ending === $other->ending;
    }

    /**
     * Whether `start()` leaves some of the line out under the same limit.
     */
    public function isLongerThan(int $limit = 4_096): bool
    {
        return strlen($this->text) > $limit;
    }

    /**
     * The beginning of a very long line, for work whose cost grows quickly with length, such as
     * matching characters inside a line and drawing.
     *
     * It is text and not a line, because whether two lines are the same is decided on all of them.
     *
     * @param  int  $limit  The most bytes to give. The cut falls before a letter with accents or a
     *                      joined emoji that would not fit whole, unless nothing else would be left.
     */
    public function start(int $limit = 4_096): string
    {
        if (! $this->isLongerThan($limit)) {
            return $this->text;
        }

        $start = (string) grapheme_extract($this->text, $limit, GRAPHEME_EXTR_MAXBYTES);

        return $start !== '' ? $start : mb_strcut($this->text, 0, $limit, 'UTF-8');
    }
}
