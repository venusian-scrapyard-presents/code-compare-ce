<?php

namespace App\Workspace;

use App\Folders\Deletion\Run as DeletionPart;
use App\Folders\Row;
use App\Folders\Runs\Progress;
use App\Folders\Sync\Run;

/**
 * Making two folders alike as the folder comparison shows it.
 */
class SyncRun extends ShownRun
{
    public function __construct(public readonly Run $run) {}

    public function name(): string
    {
        return $this->run->plan->direction->title();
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
        $part = $this->part();

        return match (true) {
            $this->isOver() => $this->summary->line(),
            $this->run->isStopping() => 'Stopping…',
            default => "{$this->name()}: ".lcfirst($part?->line() ?? '…'),
        };
    }

    public function problems(int $most): array
    {
        $problems = array_merge(...array_map(fn (object $part) => array_reverse($this->shown($part)->problems($most)), $this->run->parts));

        return array_reverse(array_slice($problems, -$most));
    }

    public function isWorkingOn(Row $row): bool
    {
        return $this->run->isWorkingOn($row);
    }

    private function part(): ?ShownRun
    {
        return is_null($current = $this->run->current()) ? null : $this->shown($current);
    }

    /**
     * A part as it is shown when it is a run by itself.
     */
    private function shown(object $part): ShownRun
    {
        return $part instanceof DeletionPart ? new DeletionRun($part) : new TransferRun($part);
    }
}
