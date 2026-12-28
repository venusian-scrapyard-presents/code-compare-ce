<?php

namespace App\Sessions;

use App\Folders\Filters;
use App\Folders\Settings;
use App\Folders\SortOrder;

/**
 * Everything a folder comparison is opened with again. The defaults are those of a new one.
 */
readonly class FolderSettings
{
    public function __construct(
        public Settings $comparison = new Settings,
        public Filters $filters = new Filters,
        public SortOrder $sort = new SortOrder,
        public Columns $columns = new Columns,
    ) {}

    /**
     * A copy with the named parts changed.
     */
    public function with(Settings|Filters|SortOrder|Columns ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
