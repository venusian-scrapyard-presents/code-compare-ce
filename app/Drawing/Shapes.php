<?php

namespace App\Drawing;

use Surface\Contracts\Drawing\Commands\Matrix;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Drawing\Commands\StrokeCap;
use Surface\Contracts\Drawing\Commands\StrokeJoin;
use Surface\Drawing\CommandBuffer;
use Surface\Drawing\PathBuilder;

/**
 * The marks of the folder view, drawn from shapes in squares of 16 points. Each path is made once, at the
 * origin, so a painter keeps what it makes of it.
 */
class Shapes
{
    /** @var array<string, Path> */
    private array $paths = [];

    private readonly Stroke $thin;

    private readonly Stroke $thick;

    public function __construct(private readonly Palette $palette)
    {
        $this->thin = new Stroke(1.0, StrokeCap::ROUND, StrokeJoin::ROUND);
        $this->thick = new Stroke(1.8, StrokeCap::ROUND, StrokeJoin::ROUND);
    }

    public function mark(CommandBuffer $buffer, Mark $mark, float $x, float $y): void
    {
        $this->at($buffer, $x, $y, function () use ($buffer, $mark): void {
            // A file has no picture of its own: its spot stands there, and what is over it is drawn here.
            if ($mark->isFolder) {
                $this->folder($buffer, $mark);
            }

            if ($mark->isLink) {
                $this->link($buffer);
            }

            if ($mark->hasError) {
                $this->error($buffer);
            }
        });
    }

    public function expander(CommandBuffer $buffer, Expander $expander, float $x, float $y): void
    {
        $this->at($buffer, $x, $y, function () use ($buffer, $expander): void {
            $color = $this->palette->color('expander');

            if ($expander === Expander::BUSY) {
                $this->busy($buffer, 1.5, $color);

                return;
            }

            $buffer->fill($this->path("expander-{$expander->name}", fn (PathBuilder $path) => $expander === Expander::OPEN
                ? $path->moveTo(2.0, 5.5)->lineTo(11.0, 5.5)->lineTo(6.5, 11.0)->close()
                : $path->moveTo(4.0, 3.5)->lineTo(9.5, 8.0)->lineTo(4.0, 12.5)->close()), $color);
        });
    }

    /**
     * The mark of a file: a small square in the colour of its status.
     */
    public function spot(CommandBuffer $buffer, string $color, float $x, float $y): void
    {
        $buffer->fillRect($x + 4.0, $y + 4.0, 8.0, 8.0, $this->palette->color($color));
    }

    /**
     * Two panes with an equals sign and a question mark between them, 88 points wide and 48 high.
     */
    public function panes(CommandBuffer $buffer, float $x, float $y): void
    {
        $this->at($buffer, $x, $y, function () use ($buffer): void {
            $outline = $this->palette->color('pane-outline');

            foreach ([0.0, 60.0] as $left) {
                $buffer->fillRect($left, 0.0, 28.0, 48.0, $outline);
                $buffer->fillRect($left + 1.0, 1.0, 26.0, 46.0, $this->palette->color('pane'));

                foreach ([18.0, 14.0, 18.0, 10.0] as $line => $width) {
                    $buffer->fillRect($left + 5.0, 9.0 + 9.0 * $line, $width, 2.0, $outline);
                }
            }

            $sign = $this->palette->color('result-unimportant');
            $buffer->stroke($this->path('question', fn (PathBuilder $path) => $path
                ->moveTo(34.0, 21.0)->lineTo(43.0, 21.0)->moveTo(34.0, 27.0)->lineTo(43.0, 27.0)
                ->moveTo(47.0, 19.0)->cubicTo(47.0, 14.5, 55.0, 14.5, 55.0, 19.5)->cubicTo(55.0, 23.0, 51.0, 23.0, 51.0, 27.0)), $this->thick, $sign);
            $buffer->fillRect(50.0, 30.0, 2.0, 2.0, $sign);
        });
    }

    public function result(CommandBuffer $buffer, GutterMark $mark, float $x, float $y): void
    {
        $this->at($buffer, $x, $y, function () use ($buffer, $mark): void {
            $color = $this->palette->color($mark->color());

            if ($mark === GutterMark::BUSY) {
                $this->busy($buffer, 3.0, $color);

                return;
            }

            if ($mark === GutterMark::FAILED) {
                $buffer->stroke($this->path('warning', fn (PathBuilder $path) => $path->moveTo(8.0, 2.0)->lineTo(14.5, 13.5)->lineTo(1.5, 13.5)->close()), $this->thin, $color);
                $buffer->fillRect(7.3, 6.0, 1.4, 4.0, $color);
                $buffer->fillRect(7.3, 11.0, 1.4, 1.4, $color);

                return;
            }

            $isAbout = $mark === GutterMark::RULES_SAME || $mark === GutterMark::UNIMPORTANT;
            $buffer->stroke($isAbout ? $this->path('about', $this->waves(...)) : $this->path('equal', $this->lines(...)), $this->thick, $color);

            if ($mark === GutterMark::DIFFERENT) {
                $buffer->stroke($this->path('slash', fn (PathBuilder $path) => $path->moveTo(11.0, 2.5)->lineTo(5.0, 13.5)), $this->thick, $color);
            }
        });
    }

    /**
     * The arrow at the header of the column the rows are sorted by.
     */
    public function sorted(CommandBuffer $buffer, bool $descending, float $x, float $y): void
    {
        $this->at($buffer, $x, $y, fn () => $buffer->fill(
            $descending
                ? $this->path('descending', fn (PathBuilder $path) => $path->moveTo(0.0, 0.0)->lineTo(8.0, 0.0)->lineTo(4.0, 5.0)->close())
                : $this->path('ascending', fn (PathBuilder $path) => $path->moveTo(0.0, 5.0)->lineTo(8.0, 5.0)->lineTo(4.0, 0.0)->close()),
            $this->palette->color('header-text'),
        ));
    }

    /**
     * Three dots in a row.
     */
    private function busy(CommandBuffer $buffer, float $left, int $color): void
    {
        foreach ([0.0, 4.0, 8.0] as $dot) {
            $buffer->fillRect($left + $dot, 7.0, 2.0, 2.0, $color);
        }
    }

    private function folder(CommandBuffer $buffer, Mark $mark): void
    {
        $outline = $this->palette->color('folder-outline');
        // Newer and different are one colour in most looks, and then one band.
        $colors = array_values(array_unique(array_map($this->palette->color(...), $mark->colors ?: ['folder'])));
        $back = $this->path('folder', fn (PathBuilder $path) => $path
            ->moveTo(1.0, 3.0)->lineTo(6.0, 3.0)->lineTo(7.5, 5.0)->lineTo(15.0, 5.0)->lineTo(15.0, 13.5)->lineTo(1.0, 13.5)->close());

        // An open one has its front leaning out, and shows the inside of its back.
        $front = $mark->isOpen
            ? $this->path('folder-front', fn (PathBuilder $path) => $path->moveTo(3.5, 7.5)->lineTo(16.0, 7.5)->lineTo(13.5, 13.5)->lineTo(1.0, 13.5)->close())
            : $back;

        if ($mark->isOpen) {
            $buffer->fill($back, $this->palette->color('window'));
            $buffer->stroke($back, $this->thin, $outline);
        }

        if ($mark->isHollow) {
            $buffer->fill($front, $this->palette->color('window'));
            $this->bands($buffer, $mark->colors === [] ? [$outline] : $colors, fn (int $color) => $buffer->stroke($front, $this->thick, $color));

            return;
        }

        $this->bands($buffer, $colors, fn (int $color) => $buffer->fill($front, $color));
        $buffer->stroke($front, $this->thin, $outline);
    }

    /**
     * Draw once for each colour, each in its own share of the square from left to right.
     *
     * @param  list<int>  $colors
     * @param  callable(int): void  $draw
     */
    private function bands(CommandBuffer $buffer, array $colors, callable $draw): void
    {
        if (count($colors) === 1) {
            $draw($colors[0]);

            return;
        }

        $width = 18.0 / count($colors);

        foreach ($colors as $index => $color) {
            $buffer->save();
            $buffer->clipRect($index * $width - 1.0, 0.0, $width, 16.0);
            $draw($color);
            $buffer->restore();
        }
    }

    /**
     * A small arrow in the lower left corner.
     */
    private function link(CommandBuffer $buffer): void
    {
        $buffer->fillRect(0.0, 8.0, 8.0, 8.0, $this->palette->color('window'));
        $buffer->stroke(
            $this->path('link', fn (PathBuilder $path) => $path->moveTo(1.5, 14.5)->lineTo(6.0, 10.0)->moveTo(2.8, 9.8)->lineTo(6.2, 9.8)->lineTo(6.2, 13.2)),
            $this->thin,
            $this->palette->color('link-mark'),
        );
    }

    /**
     * A cross over the lower right corner.
     */
    private function error(CommandBuffer $buffer): void
    {
        $buffer->stroke(
            $this->path('error', fn (PathBuilder $path) => $path->moveTo(8.5, 8.0)->lineTo(15.0, 14.5)->moveTo(15.0, 8.0)->lineTo(8.5, 14.5)),
            $this->thick,
            $this->palette->color('error-mark'),
        );
    }

    private function lines(PathBuilder $path): PathBuilder
    {
        return $path->moveTo(3.5, 6.0)->lineTo(12.5, 6.0)->moveTo(3.5, 10.0)->lineTo(12.5, 10.0);
    }

    private function waves(PathBuilder $path): PathBuilder
    {
        foreach ([6.0, 10.5] as $y) {
            $path->moveTo(3.0, $y + 0.8)->cubicTo(5.0, $y - 2.2, 6.5, $y - 1.2, 8.0, $y)->cubicTo(9.5, $y + 1.2, 11.0, $y + 2.2, 13.0, $y - 0.8);
        }

        return $path;
    }

    /**
     * @param  callable(PathBuilder): PathBuilder  $build
     */
    private function path(string $name, callable $build): Path
    {
        return $this->paths[$name] ??= $build(new PathBuilder)->path();
    }

    private function at(CommandBuffer $buffer, float $x, float $y, callable $draw): void
    {
        $buffer->save();
        $buffer->transform(new Matrix(1.0, 0.0, 0.0, 1.0, $x, $y));
        $draw();
        $buffer->restore();
    }
}
