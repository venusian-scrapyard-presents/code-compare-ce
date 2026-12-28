<?php

namespace App\Text\Recovery;

use App\Text\Side;
use Closure;

/**
 * The records of unsaved text on disk, in a folder of the app's own.
 *
 * Each run of the app has a folder in it, with a file it holds a lock on for as long as it lives. The
 * system lets go of the lock however the run ends, so a folder whose lock can be had was left behind, and
 * the records of an app that is still open are never taken for lost ones.
 *
 * A record is written beside the one before and then renamed over it, so there is a whole one at any
 * moment. What cannot be read is moved aside and never deleted.
 */
class RecordStore
{
    /** The folder of this run, once it has written something. */
    private ?string $own = null;

    /** @var array<string, resource> The locks this run holds, by folder. */
    private array $locks = [];

    public function __construct(private readonly string $folder) {}

    /**
     * Write the record of one side of a comparison, in the place of the one before.
     *
     * @param  int  $comparison  A number that tells the comparisons of this run apart.
     * @return string The file it is in.
     *
     * @throws RecordNotWritten
     */
    public function write(int $comparison, Record $record): string
    {
        $file = $this->fileOf($comparison, $record->side);

        if (! $this->put("{$file}.part", $record->toBytes()) || ! @rename("{$file}.part", $file)) {
            @unlink("{$file}.part");

            throw RecordNotWritten::in($this->folder);
        }

        return $file;
    }

    /**
     * Take a record that was left behind over as one of this run's.
     *
     * @return string The file it is in now. It stays where it is when it cannot be moved.
     */
    public function adopt(string $file, int $comparison, Side $side): string
    {
        try {
            $new = $this->fileOf($comparison, $side);
        } catch (RecordNotWritten) {
            return $file;
        }

        if (! @rename($file, $new)) {
            return $file;
        }

        $this->tidy(dirname($file));

        return $new;
    }

    public function remove(string $file): void
    {
        if (file_exists($file)) {
            @unlink($file);
        }

        $this->tidy(dirname($file));
    }

    /**
     * What runs that have ended left behind. This run holds on to it from then on, so that no other one
     * offers it as well.
     */
    public function abandoned(): LeftBehind
    {
        if (! is_dir($this->folder)) {
            return new LeftBehind;
        }

        return $this->alone(function (): LeftBehind {
            $comparisons = $damaged = [];

            foreach ($this->within($this->folder) as $run) {
                if (! is_dir($run) || $run === $this->aside() || isset($this->locks[$run]) || ! $this->lock($run)) {
                    continue;
                }

                foreach ($this->recordsIn($run, $damaged) as $sides) {
                    $comparisons[] = new LostComparison(array_column($sides, 0, 2), array_column($sides, 1, 2));
                }

                $this->tidy($run);
            }

            usort($comparisons, fn (LostComparison $one, LostComparison $other) => $one->writtenAt() <=> $other->writtenAt());

            return new LeftBehind($comparisons, $damaged);
        });
    }

    /**
     * End this run's hold on its records and on those it found. Records that are still there are offered
     * by the next run.
     */
    public function close(): void
    {
        $runs = array_keys($this->locks);
        $this->own = null;
        array_map($this->tidy(...), $runs);
        array_map(fclose(...), $this->locks);
        $this->locks = [];
    }

    /**
     * The records in the folder of a run that has ended, by the number of their comparison.
     *
     * @param  list<string>  $damaged  Gets the files that were moved aside.
     * @return array<string, list<array{Record, string, string}>> Each with its file and its side's name.
     */
    private function recordsIn(string $run, array &$damaged): array
    {
        $found = [];
        $files = array_unique(array_map(fn (string $file) => preg_replace('/\.part$/', '', $file), $this->within($run)));
        natsort($files);

        foreach ($files as $file) {
            $record = $this->read("{$file}.part");

            // A whole record that was not renamed yet is the later one. The beginning of one is worth
            // keeping only where there is nothing else.
            if (! is_null($record)) {
                rename("{$file}.part", $file);
            } elseif (file_exists("{$file}.part") && file_exists($file)) {
                unlink("{$file}.part");
            }

            $record ??= $this->read($file);

            if (is_null($record)) {
                $damaged[] = $this->moveAside(file_exists($file) ? $file : "{$file}.part");
            } else {
                $found[strtok(basename($file), '-')][] = [$record, $file, $record->side->name];
            }
        }

        return $found;
    }

    private function read(string $file): ?Record
    {
        $bytes = is_file($file) ? @file_get_contents($file) : false;

        try {
            return $bytes === false ? null : Record::fromBytes($bytes);
        } catch (UnreadableRecord) {
            return null;
        }
    }

    /**
     * @return string Where the file is now: where it was, if it cannot be moved.
     */
    private function moveAside(string $file): string
    {
        $to = $this->aside().'/'.basename(dirname($file)).'-'.basename($file);

        return $this->makeFolder($this->aside()) && @rename($file, $to) ? $to : $file;
    }

    /**
     * The file of a side in this run's folder, which is made and locked when it is not there.
     *
     * @throws RecordNotWritten
     */
    private function fileOf(int $comparison, Side $side): string
    {
        clearstatcache();

        if (is_null($this->own) || ! is_dir($this->own)) {
            $this->own = $this->alone(function (): string {
                $own = "{$this->folder}/".bin2hex(random_bytes(8));

                return $this->makeFolder($own) && $this->lock($own) ? $own : throw RecordNotWritten::in($this->folder);
            });
        }

        return "{$this->own}/{$comparison}-".strtolower($side->name).'.unsaved';
    }

    /**
     * Take the lock of a run's folder, unless another run has it.
     */
    private function lock(string $run): bool
    {
        $lock = $this->openLock("{$run}/.lock");

        if (is_null($lock) || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return false;
        }

        $this->locks[$run] = $lock;

        return true;
    }

    /**
     * Do something while no other run makes a folder here or looks through them.
     *
     * @template T
     *
     * @param  Closure(): T  $act
     * @return T
     *
     * @throws RecordNotWritten
     */
    private function alone(Closure $act): mixed
    {
        $lock = $this->makeFolder($this->folder) ? $this->openLock("{$this->folder}/.lock") : null;

        if (is_null($lock) || ! flock($lock, LOCK_EX)) {
            throw RecordNotWritten::in($this->folder);
        }

        try {
            return $act();
        } finally {
            fclose($lock);
        }
    }

    /**
     * Open a file to lock. It is not handed on to programs this one starts, which could outlive it.
     *
     * @return resource|null
     */
    private function openLock(string $file)
    {
        return @fopen($file, 'ce') ?: null;
    }

    /**
     * Take the folder of a run that has no records away, but not that of this run while it goes on.
     */
    private function tidy(string $run): void
    {
        if ($run === $this->own || ! isset($this->locks[$run]) || $this->within($run) !== []) {
            return;
        }

        @unlink("{$run}/.lock");
        @rmdir($run);
    }

    /**
     * The paths of what is in a folder, without the locks and other hidden files.
     *
     * @return list<string>
     */
    private function within(string $folder): array
    {
        $names = @scandir($folder) ?: [];

        return array_map(fn (string $name) => "{$folder}/{$name}", array_values(array_filter($names, fn (string $name) => $name[0] !== '.')));
    }

    private function put(string $file, string $bytes): bool
    {
        $handle = @fopen($file, 'wbe');

        if ($handle === false) {
            return false;
        }

        @chmod($file, 0600);
        $isWritten = @fwrite($handle, $bytes) === strlen($bytes) && fflush($handle);
        @fsync($handle);
        fclose($handle);

        return $isWritten;
    }

    private function makeFolder(string $folder): bool
    {
        return is_dir($folder) || @mkdir($folder, 0700, true);
    }

    private function aside(): string
    {
        return "{$this->folder}/aside";
    }
}
