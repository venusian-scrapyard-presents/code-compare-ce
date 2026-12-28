<?php

namespace App\Workspace;

use App\Folders\Contents\Method;

/**
 * How the user wants the contents of the selection compared.
 */
readonly class ContentAnswer
{
    /**
     * @param  bool  $includeHidden  Whether rows hidden by the filters are compared too.
     */
    public function __construct(
        public Method $method,
        public bool $includeHidden = false,
    ) {}
}
