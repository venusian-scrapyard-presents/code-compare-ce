<?php

namespace App\Runner\Sketches;

/**
 * A canvas between a text input and a button, which shows whether it has the keyboard focus and every key,
 * text and editing command it is given.
 */
class CanvasKeys extends ToolkitSketch
{
    protected string $description = 'Show the keyboard focus, keys, text and editing commands of a canvas.';

    protected function view(): string
    {
        return 'views.sketches.canvas-keys';
    }

    protected function title(): string
    {
        return 'Canvas keys';
    }
}
