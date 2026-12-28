<?php

namespace App\Folders\Transfers;

use App\Folders\EntryKind;

/**
 * Removes the folders a move has emptied. A folder that still holds anything stays, whatever that is.
 */
readonly class FolderRemoval
{
    /**
     * @param  list<string>  $folders  Paths beneath the base folder, each folder before those in it.
     */
    public function __construct(
        private string $base,
        private array $folders,
    ) {}

    /**
     * @return array<string, string> Why a folder that is empty could not be removed, by its path.
     */
    public function carryOut(): array
    {
        return Undisturbed::run(function (): array {
            $problems = [];

            foreach (array_reverse($this->folders) as $folder) {
                try {
                    $place = new Place($this->base, $folder);
                    $place->requireFolders();
                } catch (TransferFailed) {
                    // It has gone, or is reached by a link now, and so is not the folder that was emptied.
                    continue;
                }

                try {
                    if ($place->kind() === EntryKind::FOLDER && $this->isEmpty($place->path)) {
                        Disk::do(fn () => rmdir($place->path), 'What was in it was moved, but the folder could not be taken away');
                    }
                } catch (TransferFailed $e) {
                    $problems[$folder] = $e->getMessage();
                }
            }

            return $problems;
        });
    }

    private function isEmpty(string $path): bool
    {
        return array_diff(Disk::do(fn () => scandir($path), 'What was in it was moved, but the folder could not be read'), ['.', '..']) === [];
    }
}
