<?php

namespace App\Drawing;

use App\Text\Side;
use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\PathBuilder;

/**
 * Draws the thumbnail of a text comparison.
 */
class ThumbnailPainter
{
    /** The mark of the caret's row, which points at it. */
    private readonly Path $triangle;

    /** The scene last drawn. */
    private ?ThumbnailScene $before = null;

    /** @var array<string, Path> The shapes of the marks, by their colour, and the marks they were made of. */
    private array $shapes = [];

    private array $shapesFor = [];

    public function __construct(private readonly Palette $palette)
    {
        $this->triangle = new PathBuilder()->moveTo(0.0, 0.0)->lineTo(3.0, 3.0)->lineTo(0.0, 6.0)->close()->path();
    }

    /**
     * What it takes to show a scene, or null when it shows already.
     *
     * @param  bool  $whole  Whether the last scene does not show any more.
     */
    public function draw(ThumbnailScene $scene, bool $whole = false): ?Drawing
    {
        if (! $whole && $scene == $this->before) {
            return null;
        }

        $this->before = $scene;
        $layout = $scene->layout;
        $columns = 2 * $layout->column;
        $buffer = new CommandBuffer;
        $buffer->paint($this->palette->color('around'));
        $buffer->fillRect($layout->left, $layout->margin, $columns, $layout->points(), $this->palette->color('window'));

        foreach ($this->shapesOf($scene) as $color => $shape) {
            $buffer->fill($shape, $this->palette->color($color));
        }

        foreach ($scene->edits as [$point, $count, $color]) {
            $buffer->fillRect($layout->left - 3.0, $layout->margin + $point, 3.0, $count, $this->palette->color($color));
        }

        if (! is_null($scene->seen)) {
            $this->drawSeen($buffer, $scene, $columns);
        }

        if (! is_null($scene->current)) {
            $buffer->save();
            $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, 2.0, $layout->y($scene->current) - 2.5));
            $buffer->fill($this->triangle, $this->palette->color('thumbnail-current'));
            $buffer->restore();
        }

        return new Drawing($buffer->finish());
    }

    /**
     * The marks of both sides, all those of one colour as one shape. While only the text is scrolled they
     * stay, and there can be a thousand of them.
     *
     * @return array<string, Path>
     */
    private function shapesOf(ThumbnailScene $scene): array
    {
        if ($this->shapesFor === $scene->marks) {
            return $this->shapes;
        }

        $layout = $scene->layout;
        $builders = [];

        foreach (Side::cases() as $side) {
            $x = $layout->left + ($side === Side::LEFT ? 0.0 : $layout->column);

            foreach ($scene->marksOn($side) as [$point, $count, $color]) {
                ($builders[$color] ??= new PathBuilder)->rect($x, $layout->margin + $point, $layout->column, $count);
            }
        }

        $this->shapesFor = $scene->marks;

        return $this->shapes = array_map(fn (PathBuilder $builder) => $builder->path(), $builders);
    }

    /**
     * Outline what is on screen, and dim the rest.
     */
    private function drawSeen(CommandBuffer $buffer, ThumbnailScene $scene, float $columns): void
    {
        $layout = $scene->layout;
        $top = $layout->y($scene->seen[0]);
        $end = $layout->y($scene->seen[1]) + 1.0;
        $bottom = $layout->margin + $layout->points();
        $unseen = $this->palette->color('thumbnail-unseen');
        $outline = $this->palette->color('thumbnail-outline');

        foreach ([[$layout->margin, min($top, $bottom)], [max($end, $layout->margin), $bottom]] as [$from, $to]) {
            if ($to > $from) {
                $buffer->fillRect($layout->left, $from, $columns, $to - $from, $unseen);
            }
        }

        $left = $layout->left - 2.0;
        $width = $columns + 4.0;
        $buffer->fillRect($left, $top - 1.0, $width, 1.0, $outline);
        $buffer->fillRect($left, $end, $width, 1.0, $outline);
        $buffer->fillRect($left, $top, 1.0, $end - $top, $outline);
        $buffer->fillRect($left + $width - 1.0, $top, 1.0, $end - $top, $outline);
    }
}
