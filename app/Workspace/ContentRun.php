<?php

namespace App\Workspace;

use App\Folders\Runs\Progress;
use App\Folders\Contents\Run;
use App\Folders\Contents\RunState;
use App\Folders\Row;
use App\Folders\Side;

/**
 * A run of Compare Contents as a folder comparison shows it.
 */
class ContentRun extends ShownRun
{
    public function __construct(public readonly Run $run) {}

    public function name(): string
    {
        return 'Compare Contents';
    }

    public function stop(): void
    {
        $this->run->cancel();
    }

    public function progress(): Progress
    {
        return $this->run->progress();
    }

    /**
     * While the selected folders are read nobody knows how many pairs there are.
     */
    public function fraction(): ?float
    {
        return $this->run->state === RunState::READING ? null : parent::fraction();
    }

    public function line(): string
    {
        $current = $this->progress()->current;

        return match (true) {
            $this->isOver() => $this->summary->line(),
            $this->run->state === RunState::READING => 'Reading the selected folders…',
            is_null($current) => 'Comparing…',
            default => "Comparing {$current}",
        };
    }

    public function remaining(): string
    {
        return $this->run->state === RunState::READING ? '' : parent::remaining();
    }

    public function problems(int $most): array
    {
        return array_map(
            fn (Row $row) => "{$row->relativePath(Side::LEFT)}: {$this->run->outcome($row)->problem}",
            array_reverse(array_slice($this->run->failures(), -$most)),
        );
    }

    public function isWorkingOn(Row $row): bool
    {
        return $this->run->isComparing($row);
    }
}
