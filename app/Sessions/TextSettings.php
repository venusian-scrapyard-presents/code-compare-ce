<?php

namespace App\Sessions;

use App\Text\Settings;

/**
 * Everything a text comparison is opened with again. The defaults are those of a new one.
 */
readonly class TextSettings
{
    public function __construct(
        public Settings $comparison = new Settings,
        public TextFilter $filter = TextFilter::ALL,
    ) {}

    /**
     * A copy with the named parts changed.
     */
    public function with(Settings|TextFilter ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
