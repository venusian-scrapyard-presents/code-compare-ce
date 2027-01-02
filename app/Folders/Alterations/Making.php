<?php

namespace App\Folders\Alterations;

use App\Folders\EntryKind;
use App\Folders\Transfers\Disk;
use App\Folders\Transfers\Place;
use App\Folders\Transfers\TransferFailed;

/**
 * Makes a folder that is not there yet.
 */
readonly class Making extends Alteration
{
    public function __construct(string $base, string $path)
    {
        parent::__construct($base, $path, EntryKind::FOLDER);
    }

    protected function alter(Place $place): void
    {
        if (! is_null(Disk::look($place->path))) {
            throw new TransferFailed('There is something of this name already.');
        }

        Disk::do(fn () => mkdir($place->path), 'The folder could not be made');
    }
}
