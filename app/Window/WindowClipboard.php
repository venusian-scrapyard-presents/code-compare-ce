<?php

namespace App\Window;

use App\Workspace\Clipboard;
use Surface\Toolkits\Navigation\Navigator;

/**
 * The person's clipboard, as the toolkit of the open window has it. With no window there is none.
 */
class WindowClipboard implements Clipboard
{
    public function __construct(private readonly Navigator $navigator) {}

    public function write(string $text): bool
    {
        return $this->navigator->attached('main') && $this->navigator->kit('main')->clipboard()->writeText($text);
    }

    public function read(): ?string
    {
        return $this->navigator->attached('main') ? $this->navigator->kit('main')->clipboard()->readText() : null;
    }
}
