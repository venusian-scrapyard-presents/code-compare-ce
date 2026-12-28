<?php

namespace App\Folders\Transfers;

use App\Folders\Entry;
use App\Folders\EntryKind;

/**
 * Carries out one task: a file or link is copied to a temporary file in the target's folder, compared with
 * its source, and renamed over the target. Whatever goes wrong, the target holds the old file or the new
 * one, never a part. For a move the source is removed after that, once the target has been compared too.
 *
 * It needs only the disk, so it can run in a worker.
 */
class Transfer
{
    private Place $source;

    private Place $target;

    public function __construct(
        private readonly Task $task,
        private readonly SystemCopy $system = new SystemCopy,
    ) {}

    public function carryOut(): Outcome
    {
        return Undisturbed::run(function (): Outcome {
            try {
                $this->source = new Place($this->task->fromBase, $this->task->from);
                $this->target = new Place($this->task->toBase, $this->task->to);

                return $this->task->kind === EntryKind::FOLDER ? $this->makeFolder() : $this->place();
            } catch (TransferFailed $e) {
                return Outcome::failed($e->getMessage());
            }
        });
    }

    private function makeFolder(): Outcome
    {
        $this->lookAtSource();
        $this->makeFolders([...$this->target->above(), $this->target], [...$this->source->above(), $this->source]);

        return Outcome::done();
    }

    private function place(): Outcome
    {
        $before = $this->lookAtSource();
        $this->makeFolders($this->target->above(), $this->source->above());
        $this->checkTarget($before);
        $temporary = $this->target->folder().'/'.$this->task->temporary;

        try {
            $this->system->copy($this->source->path, $temporary, $this->isLink());
            $this->settle($temporary);

            if (! $this->isLikeSource($temporary) || $this->lookAtSource() !== $before) {
                throw new TransferFailed('It changed while it was being copied.');
            }

            // Something may have been put there while the copy was made.
            $this->checkTarget($before);
            Disk::do(fn () => rename($temporary, $this->target->path), 'It could not be put in its place');
        } finally {
            Disk::remove($temporary);
        }

        if ($this->task->action === Action::MOVE) {
            $this->removeSource($before);
        }

        return Outcome::done($before['size'], $before['mtime']);
    }

    /**
     * What the source is now, which has to be what it was when the folders were read.
     *
     * @return array<string, int> What tells whether it is still the same file with the same contents.
     */
    private function lookAtSource(): array
    {
        $this->source->requireFolders();
        $stat = Disk::look($this->source->path) ?? throw new TransferFailed('It is not there any more.');

        if (EntryKind::ofMode($stat['mode']) !== $this->task->kind) {
            throw new TransferFailed('It has become something else since the folders were read.');
        }

        return array_intersect_key($stat, array_flip(['dev', 'ino', 'mode', 'size', 'mtime', 'ctime']));
    }

    /**
     * Make the folders that are not there yet, each with the permissions of the one it stands for, and
     * open to its owner so that it can be filled. Another worker may be making the same ones.
     *
     * @param  list<Place>  $folders  The outermost first.
     * @param  list<Place>  $like  The folder on the source's side for each.
     */
    private function makeFolders(array $folders, array $like): void
    {
        if (! is_dir($this->task->toBase)) {
            throw new TransferFailed('The folder on the other side does not exist any more.');
        }

        foreach ($folders as $place => $folder) {
            if (is_null($folder->kind())) {
                try {
                    Disk::do(fn () => mkdir($folder->path), "The folder “{$folder->name()}” could not be made on the other side");
                    $mode = Disk::look($like[$place]->path)['mode'] ?? 0755;
                    Disk::do(fn () => chmod($folder->path, $mode & 0777 | 0700), "The folder “{$folder->name()}” was made without its permissions");
                } catch (TransferFailed $e) {
                    if ($folder->kind() !== EntryKind::FOLDER) {
                        throw $e;
                    }
                }
            }

            match ($folder->kind()) {
                EntryKind::FOLDER => null,
                EntryKind::LINK => throw new TransferFailed("On the other side “{$folder->name()}” is a link, and nothing is written through a link."),
                default => throw new TransferFailed("On the other side “{$folder->name()}” is not a folder."),
            };
        }
    }

    /**
     * Fail unless the target is what the user was told would be replaced, or nothing.
     *
     * @param  array<string, int>  $source
     */
    private function checkTarget(array $source): void
    {
        if (is_null($there = Disk::look($this->target->path))) {
            return;
        }

        if ([$there['dev'], $there['ino']] === [$source['dev'], $source['ino']] && $this->shareFolder()) {
            throw new TransferFailed('Both sides are the same file.');
        }

        $kind = EntryKind::ofMode($there['mode']);

        match (true) {
            $kind === EntryKind::FOLDER => throw new TransferFailed('There is a folder of this name on the other side.'),
            is_null($this->task->replaces) => throw new TransferFailed('A file has been put there since the folders were read.'),
            $kind !== $this->task->kind, ! $this->isExpected($this->task->replaces, $there) => throw new TransferFailed('The file on the other side has changed since the folders were read.'),
            default => null,
        };
    }

    /**
     * @param  array<string, int>  $there
     */
    private function isExpected(Entry $entry, array $there): bool
    {
        return $this->isLink()
            ? readlink($this->target->path) === $entry->target
            : $entry->size === $there['size'] && (is_null($entry->modified) || (int) floor($entry->modified) === $there['mtime']);
    }

    /**
     * Whether the source and the target are in one folder, whatever it is called on each side.
     */
    private function shareFolder(): bool
    {
        [$one, $other] = [@stat($this->source->folder()), @stat($this->target->folder())];

        return $one !== false && $other !== false && [$one['dev'], $one['ino']] === [$other['dev'], $other['ino']];
    }

    /**
     * Take the source away, now that the target is known to hold all of it.
     *
     * @param  array<string, int>  $before
     */
    private function removeSource(array $before): void
    {
        if (! $this->isLikeSource($this->target->path) || $this->lookAtSource() !== $before) {
            throw new TransferFailed('It changed right after it was copied, so it was not taken away from where it was.');
        }

        Disk::do(fn () => unlink($this->source->path), 'It was copied, but could not be taken away from where it was');
    }

    /**
     * Whether a path holds the same as the source, byte for byte, or for a link the same target.
     */
    private function isLikeSource(string $path): bool
    {
        if ($this->isLink()) {
            return Disk::do(fn () => readlink($this->source->path), 'The link could not be read')
                === Disk::do(fn () => readlink($path), 'The copy of the link could not be read');
        }

        if (EntryKind::ofMode(Disk::look($path)['mode'] ?? 0) !== EntryKind::FILE) {
            return false;
        }

        $one = Disk::do(fn () => fopen($this->source->path, 'rb'), 'It could not be read');

        try {
            $other = Disk::do(fn () => fopen($path, 'rb'), 'The copy could not be read');

            try {
                do {
                    $block = $this->read($one, 'It could not be read');

                    if ($block !== $this->read($other, 'The copy could not be read')) {
                        return false;
                    }
                } while ($block !== '');

                return true;
            } finally {
                fclose($other);
            }
        } finally {
            fclose($one);
        }
    }

    /**
     * The next megabyte of a file, less only at its end.
     *
     * @param  resource  $file
     */
    private function read($file, string $otherwise): string
    {
        return Disk::do(fn () => stream_get_contents($file, 1 << 20), $otherwise);
    }

    /**
     * Have the bytes on the disk before anything depends on them. Not every disk can say that they have
     * arrived, so the answer decides nothing.
     */
    private function settle(string $path): void
    {
        if (! $this->isLink() && ($file = @fopen($path, 'rb')) !== false) {
            @fsync($file);
            fclose($file);
        }
    }

    private function isLink(): bool
    {
        return $this->task->kind === EntryKind::LINK;
    }
}
