<?php

namespace App\Window;

use App\Workspace\DeleteQuestion;
use App\Workspace\DeletionCounter;
use Closure;
use Surface\Toolkits\Navigation\Navigator;

/**
 * Asks whether to delete in a dialog over the app's window.
 */
class WindowDeleteQuestion implements DeleteQuestion
{
    private readonly WindowDialog $dialog;

    public function __construct(Navigator $navigator)
    {
        $this->dialog = new WindowDialog($navigator);
    }

    public function ask(DeletionCounter $counter, ?bool $toTrash, Closure $answered): void
    {
        $this->dialog->present(
            'components.delete-files',
            ['counter' => $counter, 'hasTrash' => ! is_null($toTrash), 'toTrash' => $toTrash ?? false],
            fn (?array $answer) => is_null($answer) ? $answered(null, false) : $answered(...$answer),
        );
    }

    public function isAsking(): bool
    {
        return $this->dialog->isOpen();
    }
}
