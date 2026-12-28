<?php

namespace App\Text\Viewing;

/**
 * A part of a line that is shown in one way, and where it stands.
 */
readonly class Stretch
{
    public float $width;

    /**
     * @param  int  $start  The position of its first character, a byte offset into the line's text.
     * @param  int  $end  The position after its last character.
     * @param  float  $x  How far from the start of the line it begins.
     * @param  float  $each  How wide each of its characters is.
     * @param  list<int>|null  $starts  The position of each character, or null when each has one byte.
     */
    public function __construct(
        public StretchKind $kind,
        public int $start,
        public int $end,
        public float $x,
        public float $each,
        private ?array $starts = null,
    ) {
        $this->width = $this->count() * $each;
    }

    /**
     * How many characters it has.
     */
    public function count(): int
    {
        return is_null($this->starts) ? $this->end - $this->start : count($this->starts);
    }

    /**
     * The position of one of its characters by its number, or of its end.
     */
    public function position(int $character): int
    {
        return is_null($this->starts) ? $this->start + $character : $this->starts[$character] ?? $this->end;
    }

    /**
     * The number of the character a position is at or in.
     */
    public function characterAt(int $offset): int
    {
        if (is_null($this->starts) || $offset >= $this->end) {
            return min($offset, $this->end) === $this->end ? $this->count() : $offset - $this->start;
        }

        [$low, $high] = [0, count($this->starts) - 1];

        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            $this->starts[$middle] <= $offset ? $low = $middle : $high = $middle - 1;
        }

        return $low;
    }
}
