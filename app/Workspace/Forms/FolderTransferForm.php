<?php

namespace App\Workspace\Forms;

use App\Folders\Transfers\FolderPlan;
use App\Folders\Transfers\Structure;
use App\Workspace\FolderTransferCounter;

/**
 * The folder that the selection is copied or moved to, and how it is laid out there. The plan is made anew with
 * each change.
 */
class FolderTransferForm implements Form
{
    public function __construct(public readonly FolderTransferCounter $counter) {}

    public function goTo(string $folder): void
    {
        $this->counter->goTo($folder);
    }

    public function layOut(Structure $structure): void
    {
        $this->counter->layOut($structure);
    }

    public function plan(): ?FolderPlan
    {
        return $this->counter->plan();
    }

    public function problem(): ?string
    {
        return match (true) {
            $this->counter->folder === '' => null,
            ! is_dir($this->counter->folder) => 'There is no such folder.',
            ! is_writable($this->counter->folder) => 'Nothing can be put in this folder.',
            default => null,
        };
    }

    public function canStart(): bool
    {
        return $this->counter->folder !== '' && is_null($this->problem()) && $this->plan()?->isEmpty() === false;
    }
}
