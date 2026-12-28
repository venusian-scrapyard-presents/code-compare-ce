<?php

namespace App\Drawing;

use App\Text\Viewing\Ruler;
use App\Text\Viewing\Stretch;
use App\Text\Viewing\StretchKind;
use Surface\Contracts\Fonts\SetLine;
use Surface\Drawing\CommandBuffer;

/**
 * Draws lines of compared text: what differs in its colours, control characters as boxes, and the marks of
 * spaces and tabs.
 */
class LinePainter
{
    /** How high a row is: the font's line and a point. */
    public readonly float $rowHeight;

    /** Where the characters of a line stand, as this draws them. */
    public readonly Ruler $ruler;

    /**
     * @param  Lettering  $code  Sets the text, in a font whose ASCII characters are equally wide.
     * @param  Lettering  $numbers  Sets the codes of control characters.
     */
    public function __construct(
        private readonly Palette $palette,
        private readonly Lettering $code,
        private readonly Lettering $numbers,
    ) {
        $line = $code->line('M');
        $this->rowHeight = ceil(($line?->ascent() ?? 11.0) + ($line?->descent() ?? 3.0)) + 1.0;
        $this->ruler = new Ruler($code->width('M') ?: 7.0, widthOf: fn (string $character) => max(1.0, $code->width($character)));
    }

    /**
     * What shows of a line between two places across it.
     *
     * @param  float  $start  Where the line starts on the canvas, which may be left of what shows.
     */
    public function draw(CommandBuffer $buffer, TextCellLook $cell, float $start, float $y, float $from, float $to, bool $hasWhitespace): void
    {
        $stretches = $this->ruler->stretches($cell->text);
        $mark = 0;

        foreach ($stretches as $stretch) {
            if ($stretch->x + $stretch->width <= $from) {
                continue;
            }

            if ($stretch->x >= $to) {
                return;
            }

            // The characters of the stretch that show, one after another with the same colour.
            $character = max(0, (int) floor(($from - $stretch->x) / $stretch->each));
            $end = min($stretch->count(), (int) ceil(($to - $stretch->x) / $stretch->each));

            while ($character < $end) {
                $position = $stretch->position($character);

                while (isset($cell->marks[$mark]) && $cell->marks[$mark][1] <= $position) {
                    $mark++;
                }

                [$first, $last, $color] = $cell->marks[$mark] ?? [PHP_INT_MAX, PHP_INT_MAX, null];
                $isMarked = $first <= $position;
                $until = min($end, max($character + 1, $stretch->characterAt(min($stretch->end, $isMarked ? $last : $first))));
                $this->drawPiece($buffer, $cell->text, $stretch, $character, $until, $start, $y, $isMarked ? $color : null, $hasWhitespace);
                $character = $until;
            }
        }

        $last = array_last($stretches);
        $x = $start + (is_null($last) ? 0.0 : $last->x + $last->width);

        if ($this->ruler->isCut($cell->text)) {
            $this->write($buffer, $this->code->line('…'), $x, $y, 'text-whitespace');
        } elseif (! is_null($cell->ending)) {
            $this->write($buffer, $this->code->line($cell->ending), $x, $y, $cell->endingColor ?? 'text-whitespace');
        }
    }

    /**
     * A frame of one point, inside a rectangle.
     */
    public function frame(CommandBuffer $buffer, float $x, float $y, float $width, float $height, string $color): void
    {
        $color = $this->palette->color($color);
        $buffer->fillRect($x, $y, $width, 1.0, $color);
        $buffer->fillRect($x, $y + $height - 1.0, $width, 1.0, $color);
        $buffer->fillRect($x, $y + 1.0, 1.0, $height - 2.0, $color);
        $buffer->fillRect($x + $width - 1.0, $y + 1.0, 1.0, $height - 2.0, $color);
    }

    /**
     * A line of text in the middle of a height, which is a row's unless another is given.
     */
    public function write(CommandBuffer $buffer, ?SetLine $line, float $x, float $top, string $color, ?float $height = null): void
    {
        if (! is_null($line)) {
            $baseline = round($top + (($height ?? $this->rowHeight) + $line->ascent() - $line->descent()) / 2);
            $buffer->glyphs($line, $x, $baseline, $this->palette->color($color));
        }
    }

    /**
     * Some characters of one stretch, in one colour.
     */
    private function drawPiece(
        CommandBuffer $buffer,
        string $text,
        Stretch $stretch,
        int $from,
        int $to,
        float $start,
        float $y,
        ?string $color,
        bool $hasWhitespace,
    ): void {
        $x = $start + $stretch->x + $from * $stretch->each;
        $piece = substr($text, $stretch->position($from), $stretch->position($to) - $stretch->position($from));

        if ($stretch->kind === StretchKind::TAB) {
            if ($hasWhitespace) {
                $this->write($buffer, $this->code->line('»'), $x, $y, $color ?? 'text-whitespace');
            }

            return;
        }

        if ($stretch->kind === StretchKind::CONTROL) {
            $this->frame($buffer, $x + 1.0, $y + 2.0, $stretch->width - 2.0, $this->rowHeight - 4.0, $color ?? 'text');
            $code = $this->numbers->line(sprintf('%02X', mb_ord($piece)));
            $this->write($buffer, $code, $x + ($stretch->width - ($code?->advance() ?? 0.0)) / 2, $y, $color ?? 'text');

            return;
        }

        // Spaces have no look, so those at the ends are left out.
        $words = trim($piece, ' ');

        if ($words !== '') {
            $this->write($buffer, $this->code->line($words), $x + strspn($piece, ' ') * $stretch->each, $y, $color ?? 'text');
        }

        if ($hasWhitespace && str_contains($piece, ' ')) {
            $dots = rtrim(preg_replace('/[^·]/u', ' ', strtr($piece, [' ' => '·'])));
            $before = strspn($dots, ' ');
            $this->write($buffer, $this->code->line(substr($dots, $before)), $x + $before * $stretch->each, $y, $color ?? 'text-whitespace');
        }
    }
}
