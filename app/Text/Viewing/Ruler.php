<?php

namespace App\Text\Viewing;

use App\Text\Line;
use Closure;

/**
 * Where the characters of a line stand beside each other, with tabs going to the next tab stop. It
 * counts in columns, or in points when it is told how wide a column is.
 *
 * Of a very long line only the beginning is laid out. What follows it has one place, one column after
 * that beginning: the end of the line.
 */
class Ruler
{
    /** @var Closure(string): float */
    private readonly Closure $widthOf;

    /** @var array<string, list<Stretch>> */
    private array $known = [];

    /**
     * @param  float  $cell  How wide a column is, which is also how wide every printable ASCII character is.
     * @param  int  $tabStop  How many columns there are from one tab stop to the next.
     * @param  (Closure(string): float)|null  $widthOf  Measures any other character. Null counts one
     *                                                  column, or two for a wide one.
     * @param  int  $limit  The most bytes of a line that are laid out.
     * @param  int  $keep  How many lines are kept before starting over.
     */
    public function __construct(
        public readonly float $cell = 1.0,
        public readonly int $tabStop = 8,
        ?Closure $widthOf = null,
        public readonly int $limit = 4_096,
        private readonly int $keep = 1_000,
    ) {
        $this->widthOf = $widthOf ?? fn (string $character) => $cell * max(1, mb_strwidth(mb_substr($character, 0, 1)));
    }

    /**
     * How far from the start of the line a position is.
     */
    public function x(string $text, int $offset): float
    {
        $stretches = $this->stretches($text);
        $last = array_last($stretches);

        if (is_null($last)) {
            return 0.0;
        }

        if ($offset >= $last->end) {
            return $last->x + $last->width + ($offset > $last->end ? $this->cell : 0.0);
        }

        $stretch = $this->first($stretches, fn (Stretch $stretch) => $offset < $stretch->end);

        return $stretch->x + $stretch->characterAt($offset) * $stretch->each;
    }

    /**
     * The position between two characters that is nearest to a place.
     */
    public function offsetAt(string $text, float $x): int
    {
        $stretches = $this->stretches($text);
        $last = array_last($stretches);

        if (is_null($last)) {
            return 0;
        }

        if ($x >= $last->x + $last->width) {
            return $this->isCut($text) && $x > $last->x + $last->width + $this->cell / 2 ? strlen($text) : $last->end;
        }

        $stretch = $this->first($stretches, fn (Stretch $stretch) => $x < $stretch->x + $stretch->width);

        return $stretch->position(max(0, (int) round(($x - $stretch->x) / $stretch->each)));
    }

    /**
     * Whether some of the line is left out.
     */
    public function isCut(string $text): bool
    {
        return strlen($text) > $this->limit;
    }

    /**
     * How wide the widest of some lines is, or a little more when it has characters of several bytes.
     *
     * @param  iterable<string>  $texts
     */
    public function widest(iterable $texts): float
    {
        $columns = 0;

        foreach ($texts as $text) {
            // A line has no more columns than bytes and what its tabs add, so most need no closer look.
            if (strlen($text) + ($this->tabStop - 1) * substr_count($text, "\t") > $columns) {
                $columns = max($columns, $this->columns($text));
            }
        }

        return $columns * $this->cell;
    }

    /**
     * The line as stretches that are drawn alike, from its start.
     *
     * @return list<Stretch>
     */
    public function stretches(string $text): array
    {
        // An array turns a key like "12" into a number, so each has a letter before it.
        if (! isset($this->known["t{$text}"])) {
            if (count($this->known) >= $this->keep) {
                $this->known = [];
            }

            $this->known["t{$text}"] = $this->divide($this->isCut($text) ? new Line($text)->start($this->limit) : $text);
        }

        return $this->known["t{$text}"];
    }

    /**
     * @return list<Stretch>
     */
    private function divide(string $text): array
    {
        // A run of ASCII leaves its last letter to an accent that follows it.
        preg_match_all('/[\x20-\x7E]+(?![\p{M}\x{200D}])|[\x00-\x1F\x7F-\x{9F}]|\X/u', $text, $pieces, PREG_OFFSET_CAPTURE);
        $stretches = [];
        $x = 0.0;
        $like = [];

        foreach ($pieces[0] as $index => [$piece, $start]) {
            $end = $start + strlen($piece);
            $isAscii = ord($piece[0]) >= 0x20 && ord($piece[0]) < 0x7F && ($end - $start === 1 || ord($piece[1]) < 0x7F);

            if ($isAscii) {
                $stretch = new Stretch(StretchKind::TEXT, $start, $end, $x, $this->cell);
            } elseif ($piece === "\t") {
                $stop = $this->tabStop * $this->cell;

                // Widths are added up, so a place may be a hair before the stop it is on.
                $stretch = new Stretch(StretchKind::TAB, $start, $end, $x, (floor($x / $stop + 1e-6) + 1) * $stop - $x);
            } elseif (preg_match('/\A\p{Cc}/u', $piece) === 1) {
                $stretch = new Stretch(StretchKind::CONTROL, $start, $end, $x, 2 * $this->cell, [$start]);
            } else {
                // Characters of one width that follow each other are one stretch.
                $like[] = $start;
                $width = ($this->widthOf)($piece);
                $next = $pieces[0][$index + 1][0] ?? "\t";

                if (ord($next[0]) >= 0x80 && preg_match('/\A\p{Cc}/u', $next) !== 1 && ($this->widthOf)($next) === $width) {
                    continue;
                }

                $stretch = new Stretch(StretchKind::TEXT, $like[0], $end, $x, $width, $like);
                $like = [];
            }

            $stretches[] = $stretch;
            $x = $stretch->x + $stretch->width;
        }

        return $stretches;
    }

    private function columns(string $text): int
    {
        $isCut = $this->isCut($text);
        $columns = 0;

        foreach (explode("\t", $isCut ? new Line($text)->start($this->limit) : $text) as $index => $piece) {
            if ($index > 0) {
                $columns += $this->tabStop - $columns % $this->tabStop;
            }

            // A control character is shown as two columns.
            $columns += mb_strwidth($piece) + preg_match_all('/\p{Cc}/u', $piece) * 2;
        }

        return $columns + ($isCut ? 1 : 0);
    }

    /**
     * The first stretch a test holds for. It holds for every one after that too, and for the last.
     *
     * @param  non-empty-list<Stretch>  $stretches
     * @param  Closure(Stretch): bool  $holds
     */
    private function first(array $stretches, Closure $holds): Stretch
    {
        [$low, $high] = [0, count($stretches) - 1];

        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            $holds($stretches[$middle]) ? $high = $middle : $low = $middle + 1;
        }

        return $stretches[$low];
    }
}
