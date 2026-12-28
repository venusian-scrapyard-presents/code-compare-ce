<?php

namespace App\Workspace;

use App\Folders\Row;
use WeakReference;

/**
 * The folder comparison and the row a text comparison was opened from. It does not keep the row, nor
 * the tree it is in, once the folder comparison has let go of them.
 */
readonly class Origin
{
    /** @var WeakReference<Row> */
    private WeakReference $row;

    public function __construct(public Tab $tab, Row $row)
    {
        $this->row = WeakReference::create($row);
    }

    /**
     * The row, or null when it has left the folder comparison.
     */
    public function row(): ?Row
    {
        $row = $this->row->get();
        $tree = $this->tab->content instanceof FolderComparison ? $this->tab->content->tree : null;

        return ! is_null($row) && $tree?->row($row->id) === $row ? $row : null;
    }
}
