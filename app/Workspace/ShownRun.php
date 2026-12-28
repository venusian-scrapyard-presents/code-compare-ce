<?php

namespace App\Workspace;

use App\Folders\Runs\Progress;
use App\Folders\Row;

/**
 * Work on the files of a folder comparison as it is shown there: its progress, and then how it ended.
 */
abstract class ShownRun
{
    /** How the run ended, as the run's own summary. Null while it is under way. */
    public private(set) ?object $summary = null;

    /**
     * The run is over, and came to this.
     */
    public function end(object $summary): void
    {
        $this->summary = $summary;
    }

    public function isOver(): bool
    {
        return ! is_null($this->summary);
    }

    /**
     * What the command that began it is called.
     */
    abstract public function name(): string;

    abstract public function stop(): void;

    abstract public function progress(): Progress;

    /**
     * What it is doing, or how it ended.
     */
    abstract public function line(): string;

    /**
     * The last errors, the latest first, each as a path with the reason.
     *
     * @return list<string>
     */
    abstract public function problems(int $most): array;

    /**
     * Whether a worker has the files of a row now.
     */
    abstract public function isWorkingOn(Row $row): bool;

    /**
     * How much is done, from 0 to 1, or null while nobody knows.
     */
    public function fraction(): ?float
    {
        return $this->progress()->fraction();
    }

    /**
     * How much is left, once that is known, and otherwise nothing.
     */
    public function remaining(): string
    {
        return $this->isOver() ? '' : number_format($this->progress()->remaining()).' remaining';
    }

    /**
     * How many errors there were, or nothing when there were none.
     */
    public function errors(): string
    {
        $errors = $this->errorCount();

        return $errors === 0 ? '' : number_format($errors).($errors === 1 ? ' error' : ' errors');
    }

    protected function errorCount(): int
    {
        return $this->progress()->errors;
    }
}
