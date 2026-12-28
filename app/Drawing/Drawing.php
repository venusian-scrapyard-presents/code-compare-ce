<?php

namespace App\Drawing;

use Surface\Drawing\CommandBuffer;

/**
 * What to draw on a sheet: the whole of its picture.
 */
readonly class Drawing
{
    /**
     * @param  CommandBuffer  $commands  Finished.
     */
    public function __construct(
        public CommandBuffer $commands,
    ) {}
}
