<?php

namespace App\Runner\Sketches;

/**
 * Buttons that put the time, or what is in a field, on the clipboard, and one that shows the text on it.
 * The clipboard is touched only as a button is pressed.
 */
class Clipboard extends ToolkitSketch
{
    protected string $description = 'Copy text to the clipboard and paste what is on it.';

    protected function view(): string
    {
        return 'views.sketches.clipboard';
    }

    protected function title(): string
    {
        return 'Clipboard';
    }

    protected function size(): array
    {
        return [560, 380];
    }
}
