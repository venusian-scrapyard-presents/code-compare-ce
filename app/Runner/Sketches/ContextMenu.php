<?php

namespace App\Runner\Sketches;

/**
 * A canvas of numbered rows that opens a menu where a row is clicked with the secondary button, and a line
 * that says what was chosen in it last.
 */
class ContextMenu extends ToolkitSketch
{
    protected string $description = 'Show a menu opened at a point of a canvas.';

    protected function view(): string
    {
        return 'views.sketches.context-menu';
    }

    protected function title(): string
    {
        return 'Context menu';
    }

    protected function size(): array
    {
        return [560, 460];
    }
}
