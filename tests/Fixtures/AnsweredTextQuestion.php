<?php

namespace Tests\Fixtures;

use App\Workspace\Forms\Form;
use App\Workspace\TextDialog;
use App\Workspace\TextQuestion;
use Closure;

/**
 * A user who fills in the forms about a text comparison when the test says so.
 */
class AnsweredTextQuestion implements TextQuestion
{
    /** @var list<TextDialog> The dialogs that were opened. */
    public array $asked = [];

    /** The form of the last one. */
    public ?Form $form = null;

    private ?Closure $open = null;

    public function ask(TextDialog $dialog, Form $form, Closure $answered): void
    {
        [$this->asked[], $this->form, $this->open] = [$dialog, $form, $answered];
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
