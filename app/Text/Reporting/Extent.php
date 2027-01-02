<?php

namespace App\Text\Reporting;

/**
 * Which rows a report has.
 */
enum Extent
{
    case ALL;
    case CONTEXT;
    case DIFFERENCES;

    public function title(): string
    {
        return match ($this) {
            self::ALL => 'Every line',
            self::CONTEXT => 'Differences, with three lines around each',
            self::DIFFERENCES => 'Differences alone',
        };
    }

    /**
     * How many lines around a difference are shown, or null for all there are.
     */
    public function around(): ?int
    {
        return match ($this) {
            self::ALL => null,
            self::CONTEXT => 3,
            self::DIFFERENCES => 0,
        };
    }
}
