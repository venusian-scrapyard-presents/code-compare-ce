<?php

namespace App\Runner\Sketches;

/**
 * A canvas that names what a pointer does on it, with regions that have a cursor of their own, cut-off
 * labels that show their whole text as a tooltip, and a list that scrolls.
 */
class CanvasPointer extends ToolkitSketch
{
    protected string $description = 'Show the pointer, cursors and tooltips of a canvas.';

    protected function view(): string
    {
        return 'views.sketches.canvas-pointer';
    }

    protected function title(): string
    {
        return 'Canvas pointer';
    }

    protected function size(): array
    {
        return [760, 600];
    }
}
