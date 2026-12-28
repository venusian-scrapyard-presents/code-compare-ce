<?php

namespace App\Runner\Sketches;

/**
 * A window that takes files and folders dropped on it, with two panels that take their own, and a list of
 * what was dropped last.
 */
class FileDrop extends ToolkitSketch
{
    protected string $description = 'Show files and folders dropped on a window and on two panels in it.';

    protected function view(): string
    {
        return 'views.sketches.file-drop';
    }

    protected function title(): string
    {
        return 'File drop';
    }

    protected function size(): array
    {
        return [720, 520];
    }
}
