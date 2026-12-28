<?php

namespace App\Workspace;

use App\Folders\Transfers\Plan;
use Closure;

/**
 * Tells the user what copying or moving would do, and asks whether to do it. One question is open at a time.
 */
interface TransferQuestion
{
    /**
     * @param  TransferCounter  $counter  Makes the plan while the question is open.
     * @param  Closure(Plan|null): void  $answered  Given the plan that the user agreed to, or null.
     */
    public function ask(TransferCounter $counter, Closure $answered): void;

    /**
     * Whether an answer is still to come.
     */
    public function isAsking(): bool;
}
