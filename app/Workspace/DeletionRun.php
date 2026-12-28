<?php

namespace App\Workspace;

use App\Folders\Runs\Progress;
use App\Folders\Deletion\Run;
use App\Folders\Row;
use App\Folders\Runs\Stage;

/**
 * Deleting as the folder comparison shows it.
 */
class DeletionRun extends ShownRun
{
    public function __construct(public readonly Run $run) {}

    public function name(): string
    {
        return 'Delete';
    }

    public function stop(): void
    {
        $this->run->stop();
    }

    public function progress(): Progress
    {
        return $this->run->progress();
    }

    public function line(): string
    {
        $current = $this->progress()->current;
        $doing = $this->run->toTrash() ? 'Moving to the Trash' : 'Deleting';

        return match (true) {
            $this->isOver() => $this->summary->line(),
            $this->run->stage === Stage::STOPPING => is_null($current) ? 'Stopping…' : "Stopping after {$current}…",
            is_null($current) => "{$doing}…",
            default => "{$doing} {$current}",
        };
    }

    public function problems(int $most): array
    {
        $onBoth = count($this->run->plan->sides) > 1;

        return array_reverse(array_map(
            fn (array $failure) => ($onBoth ? ucfirst($failure[0]->side->word()).': ' : '')."{$failure[0]->path}: {$failure[1]}",
            array_slice($this->run->failures(), -$most),
        ));
    }

    public function isWorkingOn(Row $row): bool
    {
        return $this->run->isWorkingOn($row);
    }

    /**
     * An item that went to the trash in one piece is one error, however much was inside it.
     */
    protected function errorCount(): int
    {
        return count($this->run->failures());
    }
}
