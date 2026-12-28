<?php

namespace Tests\Fixtures;

use App\Drawing\Lettering;
use Surface\Contracts\Drawing\Commands\FontSource;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Fonts\SetLine;

/**
 * A line of text in which every character is equally wide, set without a font or a painting library.
 */
readonly class FixedLine implements SetLine
{
    public function __construct(public string $words, public float $letter = 10.0) {}

    /**
     * Lettering whose lines are these.
     */
    public static function lettering(float $letter = 10.0): Lettering
    {
        return new Lettering(fn (string $text) => new self($text, $letter));
    }

    public function advance(): float
    {
        return mb_strlen($this->words) * $this->letter;
    }

    public function ascent(): float
    {
        return 12.0;
    }

    public function descent(): float
    {
        return 3.0;
    }

    public function count(): int
    {
        return mb_strlen($this->words);
    }

    public function glyphs(): int
    {
        return 0;
    }

    public function glyphStride(): int
    {
        return 0;
    }

    public function positions(): int
    {
        return 0;
    }

    public function positionStride(): int
    {
        return 0;
    }

    public function placement(): int
    {
        return 0;
    }

    public function size(): float
    {
        return 13.0;
    }

    public function font(): FontSource
    {
        return new FontSource('none', 0);
    }

    public function library(): ?string
    {
        return 'none';
    }

    public function text(): ?string
    {
        return $this->words;
    }

    public function outline(): ?Path
    {
        return null;
    }
}
