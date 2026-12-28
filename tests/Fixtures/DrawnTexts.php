<?php

namespace Tests\Fixtures;

use App\Drawing\Drawing;
use Surface\Contracts\Drawing\Commands\BlendMode;
use Surface\Contracts\Drawing\Commands\GlyphRun;
use Surface\Contracts\Drawing\Commands\Source;
use Surface\Drawing\CommandDump;

/**
 * The texts a drawing puts on the canvas, in their order.
 */
class DrawnTexts extends CommandDump
{
    /** @var list<array{string, float, string}> Each text, how far across it begins, and its colour as `#RRGGBB`. */
    public array $texts = [];

    /**
     * @return list<array{string, float, string}>
     */
    public static function in(Drawing $drawing): array
    {
        $drawing->commands->play($texts = new self);

        return $texts->texts;
    }

    public function glyphs(GlyphRun $run, float $x, float $y, int|Source $source, BlendMode $blend = BlendMode::NORMAL): void
    {
        $this->texts[] = [(string) $run->text(), $x, sprintf('#%06X', $source & 0xFFFFFF)];
        parent::glyphs($run, $x, $y, $source, $blend);
    }
}
