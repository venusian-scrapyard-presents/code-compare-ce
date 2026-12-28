<?php

namespace App\Drawing;

use App\Text\Side;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\PathBuilder;

/**
 * Draws the two lines of the caret's row under each other, with every space and tab marked.
 */
class DetailsPainter
{
    /** How high the strip is: two rows, with half a row around them. */
    public readonly float $height;

    /** Where the lines start, right of the arrows that say which side each is. */
    public readonly float $start;

    private readonly LinePainter $lines;

    private readonly Path $left;

    private readonly Path $right;

    /** The scene last drawn. */
    private ?DetailsScene $before = null;

    public function __construct(
        private readonly Palette $palette,
        Lettering $code,
        Lettering $numbers,
    ) {
        $this->lines = new LinePainter($palette, $code, $numbers);
        $this->height = 3 * $this->lines->rowHeight;
        $this->start = 16.0;
        $this->left = new PathBuilder()->moveTo(6.0, 0.0)->lineTo(0.0, 4.0)->lineTo(6.0, 8.0)->close()->path();
        $this->right = new PathBuilder()->moveTo(0.0, 0.0)->lineTo(6.0, 4.0)->lineTo(0.0, 8.0)->close()->path();
    }

    /**
     * What it takes to show a scene, or null when it shows already.
     *
     * @param  bool  $whole  Whether the last scene does not show any more.
     */
    public function draw(DetailsScene $scene, bool $whole = false): ?Drawing
    {
        if (! $whole && $scene == $this->before) {
            return null;
        }

        $this->before = $scene;
        $buffer = new CommandBuffer;
        $buffer->paint($this->palette->color('window'));
        $buffer->fillRect(0.0, 0.0, $scene->width, 1.0, $this->palette->color('header-line'));

        foreach (Side::cases() as $index => $side) {
            if (is_null($look = $scene->on($side))) {
                continue;
            }

            $y = $this->top($index);
            $buffer->save();
            $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 5.0, $y + ($this->lines->rowHeight - 8.0) / 2));
            $buffer->fill($side === Side::LEFT ? $this->left : $this->right, $this->palette->color('line-number'));
            $buffer->restore();

            if (! is_null($look->text)) {
                $room = max(0.0, $scene->width - $this->start);
                $buffer->save();
                $buffer->clipRect($this->start, 0.0, $room, $scene->height);
                $this->lines->draw($buffer, $look, $this->start - $scene->across, $y, $scene->across, $scene->across + $room, hasWhitespace: true);
                $buffer->restore();
            }
        }

        return new Drawing($buffer->finish());
    }

    /**
     * Where a line is, the left one for 0.
     */
    private function top(int $index): float
    {
        return floor($this->lines->rowHeight / 2) + $index * $this->lines->rowHeight;
    }
}
