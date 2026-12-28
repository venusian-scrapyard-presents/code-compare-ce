<?php

namespace App\Workspace;

use App\Folders\Contents\Method;
use Closure;

/**
 * Asks the user how to compare contents. One question is open at a time.
 */
interface ContentQuestion
{
    /**
     * @param  SelectionCounter  $counter  Counts the selection while the question is open.
     * @param  Method  $method  The method that is chosen at first.
     * @param  Closure(ContentAnswer|null): void  $answered  Given null when the user wants no comparison.
     */
    public function ask(SelectionCounter $counter, Method $method, Closure $answered): void;

    /**
     * Whether an answer is still to come.
     */
    public function isAsking(): bool;
}
