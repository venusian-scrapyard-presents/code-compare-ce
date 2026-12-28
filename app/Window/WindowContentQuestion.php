<?php

namespace App\Window;

use App\Folders\Contents\Method;
use App\Workspace\ContentQuestion;
use App\Workspace\SelectionCounter;
use Closure;
use Surface\Toolkits\Navigation\Navigator;

/**
 * Asks how to compare contents in a dialog over the app's window.
 */
class WindowContentQuestion implements ContentQuestion
{
    private readonly WindowDialog $dialog;

    public function __construct(Navigator $navigator)
    {
        $this->dialog = new WindowDialog($navigator);
    }

    public function ask(SelectionCounter $counter, Method $method, Closure $answered): void
    {
        $this->dialog->present('components.compare-contents', ['counter' => $counter, 'method' => $method], $answered);
    }

    public function isAsking(): bool
    {
        return $this->dialog->isOpen();
    }
}
