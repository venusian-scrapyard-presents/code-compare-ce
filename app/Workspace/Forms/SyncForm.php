<?php

namespace App\Workspace\Forms;

use App\Folders\Sync\Direction;
use App\Folders\Sync\Plan;
use App\Workspace\SyncCounter;

/**
 * What making two folders alike would do, for the user to agree to.
 */
class SyncForm implements Form
{
    /**
     * @param  bool  $hasTrash  Whether the system has a trash to offer here.
     * @param  bool  $toTrash  Whether what is deleted goes there.
     */
    public function __construct(
        public readonly SyncCounter $counter,
        public readonly bool $hasTrash,
        public bool $toTrash,
    ) {}

    public function direction(): Direction
    {
        return $this->counter->direction;
    }

    public function plan(): ?Plan
    {
        return $this->counter->plan();
    }

    public function problem(): ?string
    {
        return null;
    }

    public function canStart(): bool
    {
        return $this->plan()?->isEmpty() === false;
    }
}
