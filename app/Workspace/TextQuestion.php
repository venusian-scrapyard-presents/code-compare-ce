<?php

namespace App\Workspace;

use App\Workspace\Forms\Form;
use Closure;

/**
 * Has the user fill in a form about a text comparison. One is open at a time.
 */
interface TextQuestion
{
    /**
     * @param  Form  $form  What the user fills in. It holds the answers once they agree.
     * @param  Closure(bool): void  $answered  Given whether the user agreed.
     */
    public function ask(TextDialog $dialog, Form $form, Closure $answered): void;

    public function isAsking(): bool;
}
