<?php

namespace App\Folders\Alterations;

use App\Folders\EntryKind;
use App\Folders\Transfers\Disk;
use App\Folders\Transfers\Outcome;
use App\Folders\Transfers\Place;
use App\Folders\Transfers\TransferFailed;

/**
 * Something done to one file, link or folder where it is. It is plain data, so a worker can be handed it, and
 * it needs only the disk.
 */
abstract readonly class Alteration
{
    /**
     * @param  string  $base  The base folder of its side.
     * @param  string  $path  Beneath the base folder, with `/` between names.
     * @param  EntryKind  $kind  What the folders showed there. Nothing is done to anything else.
     */
    public function __construct(
        public string $base,
        public string $path,
        public EntryKind $kind,
    ) {}

    public function carryOut(): Outcome
    {
        try {
            $place = new Place($this->base, $this->path);
            $place->requireFolders();
            $this->alter($place);

            return Outcome::done();
        } catch (TransferFailed $e) {
            return Outcome::failed($e->getMessage());
        }
    }

    /**
     * @throws TransferFailed
     */
    abstract protected function alter(Place $place): void;

    /**
     * What is there now, which has to be what the folders showed.
     *
     * @return array<string, int>
     *
     * @throws TransferFailed
     */
    protected function look(Place $place): array
    {
        $stat = Disk::look($place->path) ?? throw new TransferFailed('It is not there any more.');

        return EntryKind::ofMode($stat['mode']) === $this->kind
            ? $stat
            : throw new TransferFailed('It has become something else since the folders were read.');
    }

    /**
     * Fail for a link, where the system would change what the link leads to.
     *
     * @throws TransferFailed
     */
    protected function refuseLink(string $what): void
    {
        if ($this->kind === EntryKind::LINK) {
            throw new TransferFailed("A link has no {$what} of its own to change.");
        }
    }
}
