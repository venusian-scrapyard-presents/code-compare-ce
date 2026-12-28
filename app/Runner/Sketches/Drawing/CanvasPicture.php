<?php

namespace App\Runner\Sketches\Drawing;

use Closure;
use Surface\Painting\Painting;
use Surface\Drawing\PixelSurface;
use Surface\Drawing\CommandBuffer;
use Surface\Painting\Routing\RoutedPainter;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Contracts\Painting\PaintingFrameResult;

/**
 * What a sketch's canvas shows: the surface the canvas hosts and the painter that draws on it. The picture
 * is painted when draw() is called, and once more after a frame when it was asked for meanwhile, so nothing
 * is painted while nothing changes.
 */
final class CanvasPicture
{
    public readonly PixelSurface $surface;

    private ?RoutedPainter $painter = null;

    /** The surface generation the painter was last prepared for. */
    private ?int $preparedFor = null;

    /** The picture changed while a frame was being painted. */
    private bool $stale = false;

    /**
     * @param string $name the painter's name
     * @param Closure(CommandBuffer, float, float): void $picture draws onto a buffer, for a width and height in points
     */
    public function __construct(
        private readonly string $name,
        private readonly Closure $picture,
    ) {
        $this->surface = new PixelSurface();
    }

    /**
     * Paints the picture as it is now.
     */
    public function draw(): void
    {
        $painter = $this->painter();

        if (is_null($painter) || ! $this->surface->drawable()) {
            return;
        }

        if ($painter->inFlight()) {
            $this->stale = true;

            return;
        }

        $this->stale = false;
        $geometry = $this->surface->geometry();

        if ($this->preparedFor !== $this->surface->generation()) {
            if (! $painter->prepare($geometry)) {
                return;
            }

            $this->preparedFor = $this->surface->generation();
        }

        $buffer = new CommandBuffer();
        ($this->picture)($buffer, $geometry->width / $geometry->scale, $geometry->height / $geometry->scale);
        $painter->submit($buffer->finish());
    }

    private function painter(): ?RoutedPainter
    {
        if (is_null($this->painter)) {
            $this->painter = Painting::painter($this->name, PaintingRoute::INLINE);
            $this->painter?->onPainted(fn (PaintingFrameResult $frame) => $this->painted($frame));
        }

        return $this->painter;
    }

    private function painted(PaintingFrameResult $frame): void
    {
        // A frame for a size the canvas no longer has is painted again at the new one.
        $current = $this->surface->generation() === $this->preparedFor;

        if ($frame->ok && $current) {
            $this->surface->present($this->painter);
        } elseif (! $frame->ok && ! is_null($frame->error)) {
            app('log')->warning("The picture [{$this->name}] was not painted: {$frame->error}");
        }

        if ($this->stale || ! $current) {
            $this->draw();
        }
    }
}
