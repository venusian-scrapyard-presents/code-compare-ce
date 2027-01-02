<?php

namespace App\Workspace;

use App\Workspace\Forms\Form;
use Closure;

/**
 * Has the user fill in a form about a folder comparison. One is open at a time.
 */
interface FolderQuestion
{
    /**
     * @param  Form  $form  What the user fills in. It holds the answers once they agree.
     * @param  Closure(bool): void  $answered  Given whether the user agreed.
     */
    public function ask(FolderDialog $dialog, Form $form, Closure $answered): void;

    /**
     * Have the user choose an application on this computer.
     *
     * @param  Closure(string|null): void  $answered  Given its path, or null when they chose none.
     */
    public function askApplication(Closure $answered): void;

    public function isAsking(): bool;
}
