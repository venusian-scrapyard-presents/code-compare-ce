<?php

namespace App\Window;

use App\Workspace\FolderDialog;
use App\Workspace\FolderQuestion;
use App\Workspace\Forms\Form;
use Closure;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
use Surface\Toolkits\Navigation\Navigator;

/**
 * Asks with the app's own dialogs over its window, and for an application with the toolkit's panel.
 */
class WindowFolderQuestion implements FolderQuestion
{
    private readonly WindowDialog $dialog;

    private bool $isChoosing = false;

    public function __construct(private readonly Navigator $navigator)
    {
        $this->dialog = new WindowDialog($navigator);
    }

    public function ask(FolderDialog $dialog, Form $form, Closure $answered): void
    {
        $this->dialog->present("components.{$dialog->value}", ['form' => $form], fn (mixed $answer) => $answered($answer === true));
    }

    public function askApplication(Closure $answered): void
    {
        if (! $this->navigator->attached('main')) {
            $answered(null);

            return;
        }

        $isMac = PHP_OS_FAMILY === 'Darwin';
        $this->isChoosing = true;
        $this->navigator->kit('main')->openFile(
            new OpenRequest('Choose the application to open it with', $isMac ? '/Applications' : '/usr/bin', $isMac ? ['app'] : []),
            function (OpenAnswered $answer) use ($answered): void {
                $this->isChoosing = false;
                $answered($answer->path);
            },
        );
    }

    public function isAsking(): bool
    {
        return $this->isChoosing || $this->dialog->isOpen();
    }
}
