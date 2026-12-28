<?php

namespace App\Text\Editing;

use InvalidArgumentException;

/**
 * A place on one side of a comparison: in a line, as the line's number and a byte offset at the
 * start of a character or the end of the text; or on a gap, which has no line and is given by its
 * row. A row below the last one is a gap too, for typing past the end of a file.
 */
readonly class Position
{
    private function __construct(
        public ?int $line,
        public ?int $row,
        public int $offset,
    ) {
        if (min($line ?? 0, $row ?? 0, $offset) < 0) {
            throw new InvalidArgumentException('Lines, rows and offsets are counted from 0.');
        }
    }

    public static function inLine(int $line, int $offset = 0): self
    {
        return new self($line, null, $offset);
    }

    public static function onGap(int $row): self
    {
        return new self(null, $row, 0);
    }

    public function isOnGap(): bool
    {
        return is_null($this->line);
    }

    public function equals(self $other): bool
    {
        return $this->line === $other->line && $this->row === $other->row && $this->offset === $other->offset;
    }
}
