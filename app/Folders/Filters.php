<?php

namespace App\Folders;

/**
 * The filters of a folder comparison: the name filter decides what is compared, the display filter decides
 * which of the results are shown, and the folder display when the folders around them are.
 */
readonly class Filters
{
    public NameFilter $names;

    /**
     * @param  NameFilter|null  $names  Leaves out only the Finder's own files when not given.
     */
    public function __construct(
        public DisplayFilter $display = DisplayFilter::ALL,
        ?NameFilter $names = null,
        public FolderDisplay $folders = FolderDisplay::STRUCTURE,
    ) {
        $this->names = $names ?? NameFilter::parse('-.DS_Store');
    }

    /**
     * A copy with the named parts changed.
     */
    public function with(DisplayFilter|NameFilter|FolderDisplay ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }

    /**
     * Whether a row in the comparison can be hidden, so that what is shown depends on what is found.
     */
    public function canHide(): bool
    {
        return $this->display !== DisplayFilter::ALL || $this->folders === FolderDisplay::FILES;
    }
}
