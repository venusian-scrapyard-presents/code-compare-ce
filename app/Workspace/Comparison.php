<?php

namespace App\Workspace;

use App\Sessions\Session;

/**
 * An open session. What it compares may not have been read yet.
 */
abstract class Comparison implements Content
{
    /**
     * Whether what is compared has the keyboard. It has not while a path is being typed, and then the items
     * of the Edit menu, such as Copy and Select All, are for that field.
     */
    public bool $hasKeyboard = true;

    public function __construct(public private(set) Session $session) {}

    public function title(): string
    {
        return $this->session->title();
    }

    /**
     * Whether the session belongs in the list of remembered ones.
     */
    public function isRemembered(): bool
    {
        return true;
    }

    /**
     * Take a session with other settings. The workspace calls this, and stores and announces it.
     */
    public function use(Session $session): void
    {
        $this->session = $session;
    }
}
