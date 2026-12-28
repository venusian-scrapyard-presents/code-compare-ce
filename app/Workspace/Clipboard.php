<?php

namespace App\Workspace;

/**
 * The text on the person's clipboard. It is read only as a paste is carried out.
 */
interface Clipboard
{
    /**
     * Whether the text is on it now.
     */
    public function write(string $text): bool;

    /**
     * Null when there is no text on it.
     */
    public function read(): ?string;
}
