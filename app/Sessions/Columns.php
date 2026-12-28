<?php

namespace App\Sessions;

/**
 * The columns of a folder comparison, the same in both panes. The name is always shown and takes the
 * width the others leave. A width is in points, or null for the one the view starts with.
 */
readonly class Columns
{
    public function __construct(
        public bool $size = true,
        public bool $modified = true,
        public ?int $sizeWidth = null,
        public ?int $modifiedWidth = null,
    ) {}
}
