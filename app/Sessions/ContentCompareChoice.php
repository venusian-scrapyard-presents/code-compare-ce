<?php

namespace App\Sessions;

use App\Folders\Contents\Method;

/**
 * What was last chosen in the dialog that asks how to compare contents.
 */
readonly class ContentCompareChoice
{
    public function __construct(
        public Method $method = Method::BINARY,
        public bool $showResults = false,
    ) {}
}
