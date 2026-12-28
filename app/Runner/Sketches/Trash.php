<?php

namespace App\Runner\Sketches;

/**
 * A few files the sketch makes under the temporary folder, and a button that moves the next of them to
 * the system's trash. What the trash answered is shown.
 */
class Trash extends ToolkitSketch
{
    protected string $description = 'Move files of the sketch\'s own to the system\'s trash.';

    protected function view(): string
    {
        return 'views.sketches.trash';
    }

    protected function title(): string
    {
        return 'Trash';
    }

    protected function size(): array
    {
        return [620, 380];
    }
}
