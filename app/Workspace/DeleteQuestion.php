<?php

namespace App\Workspace;

use App\Folders\Deletion\Plan;
use Closure;

/**
 * Tells the user what deleting would take away, and asks whether to do it. One question is open at a time.
 */
interface DeleteQuestion
{
    /**
     * @param  DeletionCounter  $counter  Makes the plan while the question is open.
     * @param  bool  $toTrash  Whether the trash is offered as chosen. Null when there is no trash to offer.
     * @param  Closure(Plan|null, bool): void  $answered  Given the plan that the user agreed to, or null, and
     *                                                    whether it goes to the trash.
     */
    public function ask(DeletionCounter $counter, ?bool $toTrash, Closure $answered): void;

    /**
     * Whether an answer is still to come.
     */
    public function isAsking(): bool;
}
