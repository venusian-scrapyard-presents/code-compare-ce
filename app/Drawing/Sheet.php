<?php

namespace App\Drawing;

use Closure;
use Surface\Contracts\Painting\PaintingFrameResult;
use Surface\Contracts\Painting\PaintingRoute;
use Surface\Drawing\ShaderSurface;
use Surface\Painting\Painting;
use Surface\Painting\Routing\RoutedPainter;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use WeakReference;

/**
 * What a view draws on: the surface its canvas hosts, and the painter that paints it. A view keeps one
 * sheet, gives its surface to the canvas on every render, and calls draw() whenever something shown has
 * changed. However often that is, the sheet is painted once a turn of the loop. Nothing is painted while
 * nothing changes.
 *
 * The painter draws on the canvas itself, with the graphics card, and shows each frame. It keeps no
 * picture to change a part of: it draws all of what it is handed. So every frame is the whole picture.
 */
final class Sheet
{
    public readonly ShaderSurface $surface;

    private ?RoutedPainter $painter = null;

    /** The surface generation the frame last sent was drawn for. */
    private ?int $sentFor = null;

    /** The next drawing is for the next turn of the loop. */
    private ?Timer $due = null;

    /** The picture changed while a frame was being painted. */
    private bool $isStale = false;

    /** What the picture last gave does not show: nothing was drawn yet, a frame was lost, or the colours are others. */
    private bool $isWhole = true;

    /**
     * @param  string  $name  The painter's name: one for each place a sheet is shown.
     * @param  Closure(float, float, bool): ?Drawing  $picture  Given the width and height in points and
     *                                                          whether what it last gave shows no more.
     *                                                          Null when what shows is right already.
     */
    public function __construct(
        private readonly string $name,
        private readonly Closure $picture,
    ) {
        $this->surface = new ShaderSurface;
        Palette::configured()->onChange($this, static fn (self $sheet) => $sheet->drawAnew());
    }

    /**
     * Paint the picture as it is now, on the loop's next turn.
     */
    public function draw(): void
    {
        $this->due ??= app('event-loop')->at(0.0, $this->paint(...));
    }

    /**
     * Paint it on the loop's next turn whatever shows: the colours are others.
     */
    private function drawAnew(): void
    {
        $this->isWhole = true;
        $this->draw();
    }

    /**
     * Take the painter off the canvas, once what the sheet was for is closed for good. The painter itself stays
     * with the painting service under its name, so it is told to call nothing of this sheet any more.
     */
    public function close(): void
    {
        $this->due?->cancel();
        $this->painter?->onPainted(null);
        $this->painter?->release();
        [$this->due, $this->painter, $this->sentFor] = [null, null, null];
    }

    private function paint(): void
    {
        $this->due = null;
        $painter = $this->painter();

        if (is_null($painter) || ! $this->surface->drawable()) {
            return;
        }

        if ($painter->inFlight()) {
            $this->isStale = true;

            return;
        }

        $this->isStale = false;
        $geometry = $this->surface->geometry();

        // Once on the surface, the painter follows its size by itself.
        if ($painter->surface() !== $this->surface && ! $painter->prepareOn($this->surface)) {
            return;
        }

        $isWhole = $this->isWhole || $this->sentFor !== $this->surface->generation();
        $drawing = ($this->picture)($geometry->width / $geometry->scale, $geometry->height / $geometry->scale, $isWhole);

        if (! is_null($drawing)) {
            [$this->sentFor, $this->isWhole] = [$this->surface->generation(), false];
            $painter->submit($drawing->commands);
        }
    }

    private function painter(): ?RoutedPainter
    {
        if (is_null($this->painter)) {
            $this->painter = Painting::painter($this->name, PaintingRoute::INLINE);
        }

        // The sheet that paints is the one that hears of it: a painter stays when its view goes, and the
        // next view of that name has it. It outlives the sheet, so it holds the sheet weakly: what it held
        // fast would keep the sheet, and the view behind its picture, for as long as the app is open.
        $sheet = WeakReference::create($this);
        $this->painter?->onPainted(static fn (PaintingFrameResult $frame) => $sheet->get()?->painted($frame));

        return $this->painter;
    }

    private function painted(PaintingFrameResult $frame): void
    {
        $isCurrent = $this->surface->generation() === $this->sentFor;

        if (! $frame->ok) {
            $this->isWhole = true;
        }

        if (! $frame->ok && ! is_null($frame->error)) {
            app('log')->warning("The sheet [{$this->name}] was not painted: {$frame->error}");
        }

        // A frame that failed is not tried again by itself: it would fail again.
        if ($this->isStale || ! $isCurrent) {
            $this->draw();
        }
    }
}
