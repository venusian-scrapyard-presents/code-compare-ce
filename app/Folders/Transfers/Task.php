<?php

namespace App\Folders\Transfers;

use App\Folders\Entry;
use App\Folders\EntryKind;

/**
 * One thing to copy or move. It is plain data, so a worker can be handed it.
 */
readonly class Task
{
    /**
     * @param  EntryKind  $kind  What was at the source when the folders were read.
     * @param  string  $from  The path beneath the source's base folder, with `/` between names.
     * @param  string  $to  The path beneath the other base folder.
     * @param  Entry|null  $replaces  What the folders showed at the target, or null for nothing. Only that is
     *                                replaced.
     * @param  string  $temporary  The name of the temporary file, which is made in the target's folder. Who
     *                             hands out the task knows it, and can take it away when the worker dies.
     */
    public function __construct(
        public Action $action,
        public EntryKind $kind,
        public string $fromBase,
        public string $from,
        public string $toBase,
        public string $to,
        public ?Entry $replaces,
        public string $temporary,
    ) {}

    /**
     * Take away the temporary file of a worker that did not finish.
     */
    public function discard(): void
    {
        Disk::remove(new Place($this->toBase, $this->to)->folder().'/'.$this->temporary);
    }
}
