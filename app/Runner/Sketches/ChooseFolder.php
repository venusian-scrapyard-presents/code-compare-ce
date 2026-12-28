<?php

namespace App\Runner\Sketches;

/**
 * Three buttons that open a panel for one folder, for several, and for a file or a folder, and a list of
 * what was chosen last.
 */
class ChooseFolder extends ToolkitSketch
{
    protected string $description = 'Show folders and files chosen in an open panel.';

    protected function view(): string
    {
        return 'views.sketches.choose-folder';
    }

    protected function title(): string
    {
        return 'Choose folder';
    }

    protected function size(): array
    {
        return [720, 460];
    }
}
