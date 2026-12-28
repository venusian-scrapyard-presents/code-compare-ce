<?php

namespace App\Workspace;

use Closure;

/**
 * Asks the user something and goes on with the answer when it comes. One question is open at a time.
 */
interface Questions
{
    /**
     * @param  Closure(int): void  $answered  Given the number of the answer, counted from 0.
     */
    public function ask(Question $question, Closure $answered): void;

    /**
     * Ask where to save a file. The user has agreed to replace a file that is there already.
     *
     * @param  string  $name  The name to begin with.
     * @param  string|null  $folder  The folder to begin in, or null for the system's choice.
     * @param  Closure(string|null): void  $answered  Given the path, or null when the user gave none.
     */
    public function askPath(string $name, ?string $folder, Closure $answered): void;

    /**
     * Whether an answer is still to come.
     */
    public function isAsking(): bool;
}
