<?php

namespace App\Runner\Sketches;

/**
 * Ten thousand rows drawn on a canvas and a wide ruler on another, each moved by a scroll bar and by the
 * wheel, and two scroll views that follow each other.
 */
class ScrollBars extends ToolkitSketch
{
    protected string $description = 'Show scroll bars beside a canvas, and two scroll views that follow each other.';

    protected function view(): string
    {
        return 'views.sketches.scroll-bars';
    }

    protected function title(): string
    {
        return 'Scroll bars';
    }

    protected function size(): array
    {
        return [760, 680];
    }
}
