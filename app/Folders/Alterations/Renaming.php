<?php

namespace App\Folders\Alterations;

use App\Folders\EntryKind;
use App\Folders\Transfers\Disk;
use App\Folders\Transfers\Place;
use App\Folders\Transfers\TransferFailed;

/**
 * Gives something another name in the folder it is in. Nothing that has the name already is replaced.
 */
readonly class Renaming extends Alteration
{
    public function __construct(string $base, string $path, EntryKind $kind, public string $name)
    {
        parent::__construct($base, $path, $kind);
    }

    protected function alter(Place $place): void
    {
        $stat = $this->look($place);
        $target = new Place($place->folder(), $this->name);

        if (count($target->names) > 1) {
            throw new TransferFailed('A name cannot have a “/” in it.');
        }

        $there = Disk::look($target->path);

        // On a disk that does not tell case apart, the file itself is found under its name in other letters.
        if (! is_null($there) && [$there['dev'], $there['ino']] !== [$stat['dev'], $stat['ino']]) {
            throw new TransferFailed("There is something named “{$this->name}” already.");
        }

        Disk::do(fn () => rename($place->path, $target->path), 'It could not be renamed');
    }
}
