<?php

namespace App\Folders\Alterations;

use App\Folders\EntryKind;
use App\Folders\Transfers\Disk;
use App\Folders\Transfers\Place;

/**
 * Gives a file or folder another time of its last change.
 */
readonly class Stamping extends Alteration
{
    /**
     * @param  int  $time  A Unix time.
     */
    public function __construct(string $base, string $path, EntryKind $kind, public int $time)
    {
        parent::__construct($base, $path, $kind);
    }

    protected function alter(Place $place): void
    {
        $this->refuseLink('time');
        $this->look($place);
        Disk::do(fn () => touch($place->path, $this->time), 'Its time could not be changed');
    }
}
