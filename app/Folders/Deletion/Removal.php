<?php

namespace App\Folders\Deletion;

use App\Folders\EntryKind;
use App\Folders\NameFilter;
use App\Folders\Transfers\Disk;
use App\Folders\Transfers\Outcome;
use App\Folders\Transfers\Place;
use App\Folders\Transfers\TransferFailed;
use App\Folders\Transfers\Undisturbed;

/**
 * Carries out one task: a file or a link is deleted, and a folder is taken away once it is empty. Only what
 * the folders showed is deleted. A file that has changed since stays, and so does a folder that holds
 * something the folders did not show.
 *
 * It needs only the disk, so it can run in a worker.
 */
readonly class Removal
{
    public function __construct(private Task $task) {}

    /**
     * Delete it for good.
     */
    public function carryOut(): Outcome
    {
        return Undisturbed::run(function (): Outcome {
            try {
                if (is_null($place = $this->find())) {
                    return Outcome::done();
                }

                $this->task->kind === EntryKind::FOLDER
                    ? $this->removeFolder($place)
                    : Disk::do(fn () => unlink($place->path), 'It could not be deleted');

                return Outcome::done();
            } catch (TransferFailed $e) {
                return Outcome::failed($e->getMessage());
            }
        });
    }

    /**
     * Where it is, when it is still what the folders showed. Null when it is gone already, which is what
     * deleting it would come to.
     *
     * @throws TransferFailed When it has become something else, or is reached by a link now.
     */
    public function find(): ?Place
    {
        $place = new Place($this->task->base, $this->task->path);
        $place->requireFolders();

        if (is_null($stat = Disk::look($place->path))) {
            return null;
        }

        if (EntryKind::ofMode($stat['mode']) !== $this->task->kind) {
            throw new TransferFailed('It has become something else since the folders were read.');
        }

        $hasChanged = $this->task->kind === EntryKind::FILE && ($stat['size'] !== $this->task->size
            || (! is_null($this->task->modified) && $stat['mtime'] !== $this->task->modified));

        return $hasChanged ? throw new TransferFailed('It has changed since the folders were read.') : $place;
    }

    /**
     * The folder is empty by now, apart from the file the Finder may keep in it. Anything else in it was
     * not shown, or could not be deleted, and keeps the folder.
     */
    private function removeFolder(Place $place): void
    {
        $names = array_values(array_diff(Disk::do(fn () => scandir($place->path), 'It could not be read'), ['.', '..']));
        $others = array_values(array_filter($names, fn (string $name) => ! NameFilter::isFindersOwn($name) || ! is_file("{$place->path}/{$name}") || is_link("{$place->path}/{$name}")));

        if ($others !== []) {
            throw new TransferFailed("It still holds “{$others[0]}”, which was not deleted.");
        }

        foreach ($names as $name) {
            Disk::do(fn () => unlink("{$place->path}/{$name}"), "“{$name}” in it could not be deleted");
        }

        Disk::do(fn () => rmdir($place->path), 'It is empty now, but could not be taken away');
    }
}
