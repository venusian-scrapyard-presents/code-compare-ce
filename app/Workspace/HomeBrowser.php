<?php

namespace App\Workspace;

use App\Folders\ReadError;
use App\Folders\Side;
use App\Sessions\Session;
use App\Sessions\SessionKind;

/**
 * What the user does on home: choosing and opening a session, dropping folders or files, and answering
 * for a folder that is not there.
 */
class HomeBrowser
{
    public function __construct(
        private readonly Workspace $workspace,
        private readonly Tab $tab,
    ) {}

    /**
     * The session home tells about: the one that was chosen, or else the last used.
     */
    public function shown(): ?Session
    {
        $chosen = $this->home()->chosen;

        return array_find($this->workspace->recent(), fn (Session $session) => $session->key() === $chosen)
            ?? $this->workspace->recent()[0]
            ?? null;
    }

    /**
     * Choose a session in the list by its key. Choosing the one that is chosen already, as the second
     * click of a double-click does, opens it.
     */
    public function choose(string $key): void
    {
        $session = array_find($this->workspace->recent(), fn (Session $session) => $session->key() === $key);

        if (is_null($session)) {
            return;
        }

        if ($this->home()->chosen === $key) {
            $this->open($session);

            return;
        }

        $this->home()->choose($key);
        $this->workspace->touch($this->tab);
    }

    /**
     * Choose the session after the one that is chosen, or the first when none is. At the end of the list the
     * last one stays chosen.
     */
    public function chooseNext(): void
    {
        $this->chooseAt(min(($this->chosenPlace() ?? -1) + 1, count($this->workspace->recent()) - 1));
    }

    /**
     * Choose the session before the one that is chosen, or the last when none is. At the top of the list the
     * first one stays chosen.
     */
    public function choosePrevious(): void
    {
        $this->chooseAt(max(($this->chosenPlace() ?? count($this->workspace->recent())) - 1, 0));
    }

    public function openShown(): void
    {
        if (! is_null($session = $this->shown())) {
            $this->open($session);
        }
    }

    /**
     * Take the session that is shown off the list. The folders it compares are not touched.
     */
    public function forgetShown(): void
    {
        if (! is_null($session = $this->shown())) {
            $this->home()->clear();
            $this->workspace->forget($session);
        }
    }

    /**
     * Begin a folder comparison whose folders are chosen in it.
     */
    public function openEmpty(): void
    {
        $this->open(Session::folders('', ''));
    }

    /**
     * Begin a text comparison whose files are chosen in it.
     */
    public function openEmptyText(): void
    {
        $this->open($this->workspace->textSession('', ''));
    }

    /**
     * Take what was dropped: two folders or two files to compare, or one folder for the left side.
     * Anything else is refused with a notice, for no part of a drop may be passed over in silence.
     *
     * @param  list<string>  $paths
     */
    public function drop(array $paths): void
    {
        clearstatcache();
        $areFolders = array_all($paths, fn (string $path) => is_dir($path));
        $areFiles = array_all($paths, fn (string $path) => is_file($path));

        match (true) {
            $areFolders && in_array(count($paths), [1, 2], true) => $this->open(Session::folders($paths[0], $paths[1] ?? '')),
            $areFiles && count($paths) === 2 => $this->open($this->workspace->textSession($paths[0], $paths[1])),
            default => $this->refuse('Drop two folders or two files to compare them, or one folder to begin with.'),
        };
    }

    /**
     * Open the session whose folder was not there, with the path as the user left it.
     */
    public function retry(string $path): void
    {
        if (is_null($missing = $this->home()->missing)) {
            return;
        }

        $path = Session::typedPath($path);

        // The user was asked for a folder, so no path is not an answer here.
        if ($path === '') {
            $this->ask(new MissingFolder($missing->session, $missing->side, ReadError::NOT_FOUND));
        } else {
            $this->open($missing->session->withPath($missing->side, $path));
        }
    }

    public function cancel(): void
    {
        $this->home()->clear();
        $this->workspace->touch($this->tab);
    }

    /**
     * Open a session in this tab, unless a folder of it is not there: then the user is asked about it.
     */
    private function open(Session $session): void
    {
        foreach ($session->kind() === SessionKind::FOLDERS ? Side::cases() : [] as $side) {
            $path = $session->pathOn($side);
            $reason = $path === '' ? null : $this->whyNotReadable($path);

            if (! is_null($reason)) {
                $this->ask(new MissingFolder($session, $side, $reason));

                return;
            }
        }

        $this->home()->clear();
        $this->workspace->activate($this->tab);
        $this->workspace->start($session);
    }

    /**
     * Choose a session by its place in the list. Unlike a click on it, this never opens the one that is
     * chosen already.
     */
    private function chooseAt(int $place): void
    {
        $session = $this->workspace->recent()[$place] ?? null;

        if (! is_null($session) && $session->key() !== $this->home()->chosen) {
            $this->home()->choose($session->key());
            $this->workspace->touch($this->tab);
        }
    }

    /**
     * Where in the list the chosen session is, or null when none is chosen or it is not there any more.
     */
    private function chosenPlace(): ?int
    {
        return array_find_key($this->workspace->recent(), fn (Session $session) => $session->key() === $this->home()->chosen);
    }

    private function whyNotReadable(string $path): ?ReadError
    {
        clearstatcache();

        return match (true) {
            ! file_exists($path) => ReadError::NOT_FOUND,
            ! is_dir($path) => ReadError::NOT_A_FOLDER,
            ! is_readable($path) => ReadError::NOT_READABLE,
            default => null,
        };
    }

    private function ask(MissingFolder $missing): void
    {
        $this->home()->ask($missing);
        $this->workspace->touch($this->tab);
    }

    private function refuse(string $notice): void
    {
        $this->home()->notify($notice);
        $this->workspace->touch($this->tab);
    }

    private function home(): Home
    {
        return $this->tab->content;
    }
}
