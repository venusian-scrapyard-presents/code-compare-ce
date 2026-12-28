<?php

namespace App\Sessions;

use InvalidArgumentException;

/**
 * Where a window or a display is, in points, from the top left.
 */
readonly class WindowFrame
{
    public function __construct(
        public int $x = 0,
        public int $y = 0,
        public int $width = 1200,
        public int $height = 800,
    ) {
        if ($width < 1 || $height < 1) {
            throw new InvalidArgumentException("A window cannot be {$width} by {$height} points.");
        }
    }

    /**
     * Where the window opens the first time: in the middle of a display and no larger than it.
     */
    public static function firstOn(self $display): self
    {
        $size = new self;
        $width = min($size->width, $display->width);
        $height = min($size->height, $display->height);

        return new self(
            $display->x + intdiv($display->width - $width, 2),
            $display->y + intdiv($display->height - $height, 2),
            $width,
            $height,
        );
    }

    /**
     * This frame, moved if it must be to lie within the display that shows most of it, or within the
     * first display when none shows any.
     *
     * @param  list<self>  $displays
     */
    public function within(array $displays): self
    {
        if (! $displays) {
            return $this;
        }

        $shown = array_map($this->areaShared(...), $displays);
        $display = $displays[array_search(max($shown), $shown, true)];
        $width = min($this->width, $display->width);
        $height = min($this->height, $display->height);

        return new self(
            max($display->x, min($this->x, $display->x + $display->width - $width)),
            max($display->y, min($this->y, $display->y + $display->height - $height)),
            $width,
            $height,
        );
    }

    private function areaShared(self $other): int
    {
        $width = min($this->x + $this->width, $other->x + $other->width) - max($this->x, $other->x);
        $height = min($this->y + $this->height, $other->y + $other->height) - max($this->y, $other->y);

        return max(0, $width) * max(0, $height);
    }
}
