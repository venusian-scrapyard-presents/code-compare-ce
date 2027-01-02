<?php

namespace App\Folders\Alterations;

use App\Folders\Row;
use App\Folders\Side;

/**
 * One alteration, with the row it is told of with.
 */
readonly class Item
{
    /**
     * @param  Row  $row  The row that is altered, or for a new folder the one that holds it.
     * @param  string|null  $problem  Why it cannot be done, when that is known beforehand.
     */
    public function __construct(
        public Row $row,
        public Side $side,
        public Alteration $alteration,
        public ?string $problem = null,
    ) {}
}
