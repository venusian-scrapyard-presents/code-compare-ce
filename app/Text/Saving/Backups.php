<?php

namespace App\Text\Saving;

use Closure;
use InvalidArgumentException;

/**
 * Files as they were before a save replaced them, in a folder of the app's own that only the user can
 * read.
 *
 * Each file has a folder there, named by the SHA-1 of its path, with its newest backups. A backup is
 * named by the time of the save in UTC and the name of the file, with a number after the time for each
 * further save of the same second. The newest is the one with the latest time in its name, and of one
 * second the one with the highest number.
 *
 * A backup is written before the save and taken away again when the save did not replace the file, so
 * there is one for each time the file was replaced and no other. It is copied beside its place and then
 * given its name, so no name ever stands for a part of a file.
 */
readonly class Backups
{
    /**
     * @param  int  $keep  How many backups of one file stay.
     */
    public function __construct(
        public string $folder,
        public int $keep = 5,
    ) {
        if ($keep < 1) {
            throw new InvalidArgumentException("The number of backups kept of a file cannot be {$keep}.");
        }
    }

    /**
     * Do a save that may replace the file at a path, and keep what the file held if it did. Where no
     * file is, there is nothing to keep, and the save is all that happens.
     *
     * @param  int  $at  The time of the save, which the backup is named by.
     * @param  Closure(): SaveOutcome  $save
     *
     * @throws SaveFailed when the backup cannot be written. The save is not tried then.
     */
    public function saving(string $path, int $at, Closure $save): SaveOutcome
    {
        clearstatcache(true, $path);

        if (! is_file($path)) {
            return $save();
        }

        $backup = $this->write($path, $at) ?? throw SaveFailed::backupNotWritten($path, $this->folder);
        $outcome = null;

        try {
            return $outcome = $save();
        } finally {
            if ($outcome === SaveOutcome::SAVED) {
                $this->prune($path);
            } else {
                $this->remove($backup);
            }
        }
    }

    /**
     * The backups of a file, the newest first.
     *
     * @return list<string>
     */
    public function of(string $path): array
    {
        return array_keys($this->found($path));
    }

    /**
     * The folder that holds the backups of a file, there or not.
     */
    public function folderOf(string $path): string
    {
        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR) ? $path : getcwd().DIRECTORY_SEPARATOR.$path;

        return $this->folder.DIRECTORY_SEPARATOR.sha1($absolute);
    }

    /**
     * Copy a file into its folder, under the next name of that second.
     *
     * @return string|null The backup, or null when it could not be written.
     */
    private function write(string $path, int $at): ?string
    {
        $from = @fopen($path, 'rb');

        if ($from === false) {
            return null;
        }

        $folder = $this->folderOf($path);
        $part = $folder.DIRECTORY_SEPARATOR.'.part';
        $backup = $this->makeFolder($folder) && $this->fill($part, $from) ? $this->place($part, $path, $at) : null;
        fclose($from);

        if (is_null($backup)) {
            $this->remove($part);
        }

        return $backup;
    }

    /**
     * @param  resource  $from
     */
    private function fill(string $part, $from): bool
    {
        $to = @fopen($part, 'wbe');

        if ($to === false) {
            return false;
        }

        @chmod($part, 0600);
        $copied = @stream_copy_to_stream($from, $to);

        // A disk that fills up can take a part of a file without an error.
        $isWritten = $copied === fstat($from)['size'] && fflush($to) && @fsync($to) && fstat($to)['size'] === $copied;
        fclose($to);

        return $isWritten;
    }

    /**
     * Give a finished copy its name: that of its second, with the number after the highest there is. A
     * link takes a name only while nothing has it, so two runs of the app that save at one moment each
     * get a name of their own; on a disk that has no links the copy is renamed.
     *
     * @return string|null The backup, or null when it could not be named.
     */
    private function place(string $part, string $path, int $at): ?string
    {
        $stamp = gmdate('Ymd-His', $at);
        $numbers = array_column(array_filter($this->found($path), fn (array $order) => $order[0] === $stamp), 1);

        for ($number = max([0, ...$numbers]) + 1; ; $number++) {
            $backup = dirname($part).DIRECTORY_SEPARATOR.$stamp.($number > 1 ? "-{$number}" : '').'-'.basename($path);

            if (@link($part, $backup)) {
                @unlink($part);

                return $backup;
            }

            clearstatcache(true, $backup);

            if (! file_exists($backup)) {
                return @rename($part, $backup) ? $backup : null;
            }
        }
    }

    /**
     * Delete the backups of a file beyond the newest that are kept.
     */
    private function prune(string $path): void
    {
        foreach (array_slice($this->of($path), $this->keep) as $old) {
            @unlink($old);
        }
    }

    /**
     * Take a file out of a file's folder, and the folder away when nothing else is in it.
     */
    private function remove(string $file): void
    {
        if (file_exists($file)) {
            @unlink($file);
        }

        @rmdir(dirname($file));
    }

    /**
     * The backups of a file with the time and the number in their names, the newest first. Whatever else
     * is in the folder is not among them.
     *
     * @return array<string, array{string, int}>
     */
    private function found(string $path): array
    {
        $folder = $this->folderOf($path);
        $ending = '-'.basename($path);
        $found = [];

        foreach (@scandir($folder) ?: [] as $name) {
            $isBackup = str_ends_with($name, $ending)
                && preg_match('/^(\d{8}-\d{6})(?:-(\d+))?$/D', substr($name, 0, -strlen($ending)), $parts) === 1;

            if ($isBackup) {
                $found[$folder.DIRECTORY_SEPARATOR.$name] = [$parts[1], (int) ($parts[2] ?? 1)];
            }
        }

        uasort($found, fn (array $one, array $other) => $other <=> $one);

        return $found;
    }

    private function makeFolder(string $folder): bool
    {
        return is_dir($folder) || @mkdir($folder, 0700, true) || is_dir($folder);
    }
}
