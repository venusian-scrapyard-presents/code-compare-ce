<?php

namespace App\Window;

use App\Workspace\TransferCounter;
use App\Workspace\TransferQuestion;
use Closure;
use Surface\Toolkits\Navigation\Navigator;

/**
 * Asks whether to copy or move in a dialog over the app's window.
 */
class WindowTransferQuestion implements TransferQuestion
{
    private readonly WindowDialog $dialog;

    public function __construct(Navigator $navigator)
    {
        $this->dialog = new WindowDialog($navigator);
    }

    public function ask(TransferCounter $counter, Closure $answered): void
    {
        $this->dialog->present('components.transfer-files', ['counter' => $counter], $answered);
    }

    public function isAsking(): bool
    {
        return $this->dialog->isOpen();
    }
}
