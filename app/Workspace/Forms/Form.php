<?php

namespace App\Workspace\Forms;

/**
 * What a dialog of the folder comparison asks for, and what is filled in so far.
 */
interface Form
{
    /**
     * Why it cannot be agreed to as it is, for the user to read. Null when nothing is wrong, or when what is
     * wrong is only that nothing was filled in yet.
     */
    public function problem(): ?string;

    public function canStart(): bool;
}
