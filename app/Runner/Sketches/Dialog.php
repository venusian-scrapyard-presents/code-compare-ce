<?php

namespace App\Runner\Sketches;

/**
 * A button that opens a dialog over the window, with a view of its own in it, and lines that say what was
 * answered last.
 */
class Dialog extends ToolkitSketch
{
    protected string $description = 'Show a dialog that holds a view, with a radio group, and what it answers.';

    protected function view(): string
    {
        return 'views.sketches.dialog';
    }

    protected function title(): string
    {
        return 'Dialog';
    }

    protected function size(): array
    {
        return [620, 440];
    }
}
