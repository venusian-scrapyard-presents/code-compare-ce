<?php

namespace App\Window;

use App\Workspace\Trash;
use Surface\Toolkits\Navigation\Navigator;

/**
 * The system's trash, as the toolkit of the open window reaches it. With no window there is none.
 */
class WindowTrash implements Trash
{
    public function __construct(private readonly Navigator $navigator) {}

    public function isThere(): bool
    {
        return $this->navigator->attached('main') && $this->navigator->kit('main')->trash()->available();
    }

    public function put(string $path): ?string
    {
        return $this->navigator->attached('main')
            ? $this->navigator->kit('main')->trash()->put($path)
            : 'There is no window, and so no trash to move it to.';
    }
}
