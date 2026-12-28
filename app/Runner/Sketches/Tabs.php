<?php

namespace App\Runner\Sketches;

/**
 * Tabs that open, close, refuse to close and are dragged along their bar, each with a page that keeps what is
 * typed on it, and a line that says what was asked last.
 */
class Tabs extends ToolkitSketch
{
    protected string $description = 'Show tabs that open, close, refuse to close, carry a mark and are reordered.';

    protected function view(): string
    {
        return 'views.sketches.tabs';
    }

    protected function title(): string
    {
        return 'Tabs';
    }

    protected function size(): array
    {
        return [720, 420];
    }
}
