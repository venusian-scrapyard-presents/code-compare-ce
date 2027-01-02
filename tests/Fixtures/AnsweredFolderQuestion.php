<?php

namespace Tests\Fixtures;

use App\Workspace\FolderDialog;
use App\Workspace\FolderQuestion;
use App\Workspace\Forms\Form;
use Closure;

/**
 * A user who fills in the forms about a folder comparison when the test says so.
 */
class AnsweredFolderQuestion implements FolderQuestion
{
    /** @var list<FolderDialog> The dialogs that were opened. */
    public array $asked = [];

    /** The form of the last one. */
    public ?Form $form = null;

    /** The application that is chosen, or null for none. */
    public ?string $application = null;

    private ?Closure $open = null;

    public function ask(FolderDialog $dialog, Form $form, Closure $answered): void
    {
        [$this->asked[], $this->form, $this->open] = [$dialog, $form, $answered];
    }

    public function askApplication(Closure $answered): void
    {
        $answered($this->application);
    }

    public function isAsking(): bool
    {
        return ! is_null($this->open);
    }

    public function answer(bool $agreed): void
    {
        [$open, $this->open] = [$this->open, null];
        $open($agreed);
    }
}
