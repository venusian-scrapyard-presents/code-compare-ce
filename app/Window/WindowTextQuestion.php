<?php

namespace App\Window;

use App\Workspace\Forms\Form;
use App\Workspace\TextDialog;
use App\Workspace\TextQuestion;
use Closure;
use Surface\Toolkits\Navigation\Navigator;

/**
 * Asks with the app's own dialogs over its window.
 */
class WindowTextQuestion implements TextQuestion
{
    private readonly WindowDialog $dialog;

    public function __construct(Navigator $navigator)
    {
        $this->dialog = new WindowDialog($navigator);
    }

    public function ask(TextDialog $dialog, Form $form, Closure $answered): void
    {
        $this->dialog->present("components.{$dialog->value}", ['form' => $form], fn (mixed $answer) => $answered($answer === true));
    }

    public function isAsking(): bool
    {
        return $this->dialog->isOpen();
    }
}
