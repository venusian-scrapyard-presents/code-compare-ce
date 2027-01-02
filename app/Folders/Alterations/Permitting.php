<?php

namespace App\Folders\Alterations;

use App\Folders\EntryKind;
use App\Folders\Transfers\Disk;
use App\Folders\Transfers\Place;

/**
 * Allows and forbids reading, writing and running a file or folder. What is not named stays as it is.
 */
readonly class Permitting extends Alteration
{
    /**
     * @param  int  $allow  The permission bits to set, such as 0200 for its owner to write.
     * @param  int  $forbid  Those to clear.
     */
    public function __construct(string $base, string $path, EntryKind $kind, public int $allow, public int $forbid)
    {
        parent::__construct($base, $path, $kind);
    }

    protected function alter(Place $place): void
    {
        $this->refuseLink('permissions');
        $mode = $this->look($place)['mode'] & 07777;
        $wanted = $mode & ~$this->forbid | $this->allow;

        if ($wanted !== $mode) {
            Disk::do(fn () => chmod($place->path, $wanted), 'Its permissions could not be changed');
        }
    }
}
