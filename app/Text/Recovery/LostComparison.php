<?php

namespace App\Text\Recovery;

use App\Text\Side;

/**
 * A comparison that had unsaved text when the app ended without having asked about it: a record of one
 * side or of both.
 */
readonly class LostComparison
{
    /**
     * @param  non-empty-array<string, Record>  $records  By the side's name.
     * @param  non-empty-array<string, string>  $files  The file each record is in, by the side's name.
     */
    public function __construct(
        public array $records,
        public array $files,
    ) {}

    /**
     * What tells it from the others that were found.
     */
    public function key(): string
    {
        return sha1(implode("\0", $this->files));
    }

    public function record(Side $side): ?Record
    {
        return $this->records[$side->name] ?? null;
    }

    public function path(Side $side): string
    {
        return $this->record($side)?->path ?? $this->record($side->other())->otherPath;
    }

    /**
     * When the last of its text was written down, as a Unix time.
     */
    public function writtenAt(): int
    {
        return max(array_map(fn (Record $record) => $record->writtenAt, $this->records));
    }
}
