<?php

namespace App\Workspace;

use App\Folders\ReadError;
use App\Folders\Side;
use App\Sessions\Session;

/**
 * A folder that kept a session from opening. The user gives another path for it, tries again, or lets it be.
 */
readonly class MissingFolder
{
    public function __construct(
        public Session $session,
        public Side $side,
        public ReadError $reason,
    ) {}

    public function path(): string
    {
        return $this->session->pathOn($this->side);
    }
}
