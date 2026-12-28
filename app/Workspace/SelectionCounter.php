<?php

namespace App\Workspace;

use App\Folders\SelectionCount;

/**
 * Counts what is selected on each side of a folder comparison. Its count is a `SelectionCount`.
 */
class SelectionCounter extends Counter
{
    protected function fresh(): SelectionCount
    {
        return new SelectionCount($this->comparison->tree, $this->comparison->selection, $this->includeHidden);
    }
}
