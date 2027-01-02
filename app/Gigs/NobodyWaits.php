<?php

namespace App\Gigs;

use RuntimeException;

/**
 * What a worker is doing is not wanted any more, because the tab it was for is closed or shows something else.
 */
class NobodyWaits extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Nobody waits for the comparison any more.');
    }
}
