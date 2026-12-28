<?php

namespace App\Drawing;

use App\Text\Side;
use App\Text\Viewing\CopyMark;
use App\Text\Viewing\Ruler;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\PathBuilder;

/**
 * Draws scenes of the text view: the whole of one, or only the rows that differ from the one before.
 */
class TextPainter
{
    /** How high a row is: the font's line and a point. */
    public readonly float $rowHeight;

    /** How wide a digit of a line number is. */
    public readonly float $digitWidth;

    /** Where the characters of a line stand, as this draws them. */
    public readonly Ruler $ruler;

    private readonly LinePainter $lines;

    private readonly Stroke $thin;

    /** The scene last drawn. */
    private ?TextScene $before = null;

    /** @var array<string, Path> The lines over a gap, by its width and where they begin. */
    private array $hatches = [];

    /** The triangle on a bar whose rows are hidden, and on one whose rows are shown. */
    private readonly Path $closed;

    private readonly Path $open;

    /** The copy buttons in a square of ten points: the arrow to the right and to the left, and the cross for lines that are taken out. */
    private readonly Path $right;

    private readonly Path $left;

    private readonly Path $cross;

    private readonly Stroke $thick;

    /**
     * @param  Lettering  $code  Sets the text of both files, in a font whose ASCII characters are equally wide.
     * @param  Lettering  $numbers  Sets line numbers and the small text on bars.
     */
    public function __construct(
        private readonly Palette $palette,
        private readonly Lettering $code,
        private readonly Lettering $numbers,
    ) {
        $this->lines = new LinePainter($palette, $code, $numbers);
        $this->rowHeight = $this->lines->rowHeight;
        $this->digitWidth = $numbers->width('0');
        $this->ruler = $this->lines->ruler;
        $this->thin = new Stroke(1.0);
        $this->thick = new Stroke(1.6);
        $this->closed = new PathBuilder()->moveTo(1.0, 1.0)->lineTo(5.0, 4.0)->lineTo(1.0, 7.0)->close()->path();
        $this->open = new PathBuilder()->moveTo(0.0, 2.0)->lineTo(6.0, 2.0)->lineTo(3.0, 6.0)->close()->path();
        $this->right = self::arrow(fn (float $x) => $x);
        $this->left = self::arrow(fn (float $x) => 10.0 - $x);
        $this->cross = new PathBuilder()->moveTo(2.0, 2.0)->lineTo(8.0, 8.0)->moveTo(8.0, 2.0)->lineTo(2.0, 8.0)->path();
    }

    /**
     * What it takes to show a scene, or null when it shows already.
     *
     * @param  bool  $whole  Whether the last scene does not show any more.
     */
    public function draw(TextScene $scene, bool $whole = false): ?Drawing
    {
        if (! $whole && $scene == $this->before) {
            return null;
        }

        $this->before = $scene;
        $buffer = new CommandBuffer;
        $this->drawAll($buffer, $scene);

        return new Drawing($buffer->finish());
    }

    private function drawAll(CommandBuffer $buffer, TextScene $scene): void
    {
        $layout = $scene->layout;
        $buffer->paint($this->palette->color('around'));
        $this->drawRows($buffer, $scene, array_values($scene->rows));

        foreach (Side::cases() as $index => $side) {
            if (! is_null($message = $scene->messages[$index])) {
                $this->drawMessage($buffer, $layout->pane($side), $message);
            }
        }

        $divider = $layout->divider();
        $buffer->fillRect($divider->x, 0.0, $divider->width, $layout->height, $this->palette->color('splitter'));

        if (! is_null($scene->dropSide)) {
            $pane = $layout->pane($scene->dropSide);
            $buffer->fillRect($pane->x, $pane->y, $pane->width, $pane->height, $this->palette->color('drop'));
        }
    }

    /**
     * @param  list<TextRowLook>  $looks
     */
    private function drawRows(CommandBuffer $buffer, TextScene $scene, array $looks): void
    {
        $layout = $scene->layout;

        foreach (Side::cases() as $side) {
            $text = $layout->text($side);
            $buffer->save();
            $buffer->clipRect($text->x, 0.0, $text->width, $layout->height);

            foreach ($looks as $look) {
                if (! is_null($cell = $look->cellOn($side))) {
                    $this->drawCell($buffer, $scene, $look, $cell, $text);
                }
            }

            $buffer->restore();
            $this->drawGutter($buffer, $scene, $side, $looks);
        }

        foreach ($looks as $look) {
            if (! is_null($look->hidden)) {
                $this->drawBar($buffer, $scene, $look);
            }
        }
    }

    private function drawCell(CommandBuffer $buffer, TextScene $scene, TextRowLook $look, TextCellLook $cell, Rect $text): void
    {
        $layout = $scene->layout;
        $y = $layout->y($look->top);
        $height = $layout->rowHeight;
        $start = $text->x - $layout->left;
        $buffer->fillRect($text->x, $y, $text->width, $height, $this->palette->color($cell->background));

        if (is_null($cell->text)) {
            $this->drawGap($buffer, $text, $y, $height, $layout->left, $look->top * $height);
        }

        if (! is_null($cell->selected)) {
            [$from, $to] = $cell->selected;
            $from = max($text->x, $start + $from);
            $to = is_null($to) ? $text->x + $text->width : min($text->x + $text->width, $start + $to);

            if ($to > $from) {
                $buffer->fillRect($from, $y, $to - $from, $height, $this->palette->color($scene->hasFocus ? 'selection' : 'selected-text-unfocused'));
            }
        }

        if ($look->isCurrent) {
            $this->lines->frame($buffer, $text->x, $y, $text->width, $height, 'current-row');
        }

        if (! is_null($cell->text)) {
            $this->lines->draw($buffer, $cell, $start, $y, $layout->left, $layout->left + $text->width, $scene->hasWhitespace);
        }

        if (! is_null($cell->caret)) {
            $buffer->fillRect(round($start + $cell->caret), $y, 2.0, $height, $this->palette->color('text'));
        }
    }

    /**
     * Lines from the lower left to the upper right, eight points apart. They belong to the list and not to
     * the canvas: they go on from one row to the next, and move as it is scrolled.
     */
    private function drawGap(CommandBuffer $buffer, Rect $text, float $y, float $height, float $left, float $top): void
    {
        $begin = (int) round($left + $top) % 8;
        $path = $this->hatches["{$text->width} {$height} {$begin}"] ??= $this->hatch($text->width, $height, $begin);

        $buffer->save();
        $buffer->clipRect($text->x, $y, $text->width, $height);
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, $text->x, $y));
        $buffer->stroke($path, $this->thin, $this->palette->color('gap'));
        $buffer->restore();
    }

    private function hatch(float $width, float $height, int $begin): Path
    {
        // One for each of the eight beginnings is enough until the width changes.
        $this->hatches = count($this->hatches) >= 32 ? [] : $this->hatches;
        $path = new PathBuilder;

        for ($x = 8.0 - $begin; $x < $width + $height + 8.0; $x += 8.0) {
            $path->moveTo($x, 0.0)->lineTo($x - $height, $height);
        }

        return $path->path();
    }

    /**
     * @param  list<TextRowLook>  $looks
     */
    private function drawGutter(CommandBuffer $buffer, TextScene $scene, Side $side, array $looks): void
    {
        $layout = $scene->layout;
        $pane = $layout->pane($side);
        $width = min($pane->width, $layout->gutterWidth($side));
        $line = $pane->x + $layout->buttons - 3.0;
        $color = $this->palette->color('bracket');

        foreach ($looks as $look) {
            if (is_null($cell = $look->cellOn($side))) {
                continue;
            }

            $y = $layout->y($look->top);
            $buffer->fillRect($pane->x, $y, $width, $layout->rowHeight, $this->palette->color('around'));

            if (! is_null($cell->number)) {
                $number = $this->numbers->line((string) $cell->number);
                $this->lines->write($buffer, $number, $layout->numberEnd($side) - ($number?->advance() ?? 0.0), $y, 'line-number');
            }

            if (! is_null($cell->change)) {
                $buffer->fillRect($layout->changeStart($side), $y, $layout->change, $layout->rowHeight, $this->palette->color($cell->change));
            }

            if (! is_null($cell->bracket)) {
                $from = $cell->bracket->hasStart() ? 2.0 : 0.0;
                $to = $cell->bracket->hasEnd() ? $layout->rowHeight - 3.0 : $layout->rowHeight;
                $buffer->fillRect($line, $y + $from, 1.0, $to - $from, $color);

                if ($cell->bracket->hasStart()) {
                    $buffer->fillRect($line, $y + $from, 3.0, 1.0, $color);
                }

                if ($cell->bracket->hasEnd()) {
                    $buffer->fillRect($line, $y + $to, 3.0, 1.0, $color);
                }
            }

            if (! is_null($cell->button)) {
                $this->drawButton($buffer, $side, $cell->button, $cell->buttonIsOfSelection, $pane->x + 0.5, $y + ($layout->rowHeight - 10.0) / 2);
            }
        }
    }

    /**
     * The button that copies to the other side: an arrow that points there, a cross where lines are only
     * taken out there, or both. The arrow of the selected rows has a colour of its own.
     */
    private function drawButton(CommandBuffer $buffer, Side $side, CopyMark $mark, bool $isOfSelection, float $x, float $y): void
    {
        $color = $isOfSelection ? 'copy-button-selection' : 'copy-button';

        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, $x, $y));

        if ($mark !== CopyMark::REMOVE) {
            $arrow = $side === Side::LEFT ? $this->right : $this->left;
            $buffer->fill($arrow, $this->palette->color($color));
            $buffer->stroke($arrow, $this->thin, $this->palette->color("{$color}-edge"));
        }

        if ($mark === CopyMark::REMOVE) {
            $buffer->stroke($this->cross, $this->thick, $this->palette->color('copy-button-removes'));
        } elseif ($mark === CopyMark::COPY_AND_REMOVE) {
            // The same cross at half its size, in the corner behind the arrow.
            $buffer->transform(new Matrix(0.6, 0.0, 0.0, 0.6, $side === Side::LEFT ? -1.0 : 5.0, 5.0));
            $buffer->stroke($this->cross, $this->thick, $this->palette->color('copy-button-removes'));
        }

        $buffer->restore();
    }

    /**
     * An arrow with a shaft, ten points wide and high.
     *
     * @param  callable(float): float  $across  Where a place across is, which turns it around.
     */
    private static function arrow(callable $across): Path
    {
        return new PathBuilder()
            ->moveTo($across(0.5), 3.5)->lineTo($across(4.5), 3.5)->lineTo($across(4.5), 0.5)->lineTo($across(9.5), 5.0)
            ->lineTo($across(4.5), 9.5)->lineTo($across(4.5), 6.5)->lineTo($across(0.5), 6.5)->close()->path();
    }

    /**
     * The bar for hidden rows: a triangle to open it with and how many there are, or a mere line.
     */
    private function drawBar(CommandBuffer $buffer, TextScene $scene, TextRowLook $look): void
    {
        $rect = $scene->rect($look);

        if (! $scene->hasCounts) {
            $buffer->fillRect($rect->x, $rect->y, $rect->width, $rect->height, $this->palette->color('gap'));

            return;
        }

        $buffer->fillRect($rect->x, $rect->y, $rect->width, $rect->height, $this->palette->color('around'));
        $count = $this->numbers->line(number_format($look->hidden).($look->hidden === 1 ? ' line' : ' lines'));

        foreach (Side::cases() as $side) {
            $pane = $scene->layout->pane($side);
            $buffer->save();
            $buffer->clipRect($pane->x, $rect->y, $pane->width, $rect->height);
            $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, $pane->x + 3.0, $rect->y));
            $buffer->fill($look->isOpen ? $this->open : $this->closed, $this->palette->color('line-number'));
            $buffer->restore();
            $buffer->save();
            $buffer->clipRect($pane->x, $rect->y, $pane->width, $rect->height);
            $this->lines->write($buffer, $count, $scene->layout->text($side)->x, $rect->y, 'line-number', $rect->height);
            $buffer->restore();
        }
    }

    private function drawMessage(CommandBuffer $buffer, Rect $pane, string $message): void
    {
        $line = $this->code->line($this->code->cut($message, max(0.0, $pane->width - 24.0)));

        if (! is_null($line)) {
            $this->lines->write($buffer, $line, $pane->x + ($pane->width - $line->advance()) / 2, round($pane->height / 3), 'message');
        }
    }
}
