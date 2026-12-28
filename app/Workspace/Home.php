<?php

namespace App\Workspace;

/**
 * Home, where a comparison starts.
 */
class Home implements Content
{
    /** The key of the session chosen in the list, or null until one is. */
    public private(set) ?string $chosen = null;

    /** Something to tell the user that needs no answer, until the next thing they do. */
    public private(set) ?string $notice = null;

    /** The folder the user is asked about, or null while nothing is asked. */
    public private(set) ?MissingFolder $missing = null;

    public function kind(): TabKind
    {
        return TabKind::HOME;
    }

    public function title(): string
    {
        return 'Home';
    }

    public function choose(string $session): void
    {
        $this->clear();
        $this->chosen = $session;
    }

    public function notify(string $notice): void
    {
        $this->clear();
        $this->notice = $notice;
    }

    public function ask(MissingFolder $missing): void
    {
        $this->clear();
        $this->missing = $missing;
    }

    /**
     * Let go of the notice and of the question. The choice in the list stays.
     */
    public function clear(): void
    {
        [$this->notice, $this->missing] = [null, null];
    }
}
