<?php

namespace App\Commands;

/**
 * Commands that stand in a context menu as one item, which opens to show them.
 */
readonly class Submenu
{
    /**
     * @param  non-empty-list<string>  $ids  The commands in it.
     */
    public function __construct(
        public string $title,
        public array $ids,
    ) {}
}
