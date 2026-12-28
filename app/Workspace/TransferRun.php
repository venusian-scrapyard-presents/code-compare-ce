<?php

namespace App\Workspace;

use App\Folders\Runs\Progress;
use App\Folders\Row;
use App\Folders\Runs\Stage;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Run;

/**
 * Copying or moving as the folder comparison shows it.
 */
class TransferRun extends ShownRun
{
    public function __construct(public readonly Run $run) {}

    public function name(): string
    {
        return "{$this->action()->title()} to ".ucfirst($this->run->plan->to->word());
    }

    public function action(): Action
    {
        return $this->run->plan->action;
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
        $doing = $this->action() === Action::COPY ? 'Copying' : 'Moving';

        return match (true) {
            $this->isOver() => $this->summary->line(),
            $this->run->stage === Stage::STOPPING => is_null($current) ? 'Stopping…' : "Stopping after {$current}…",
            $this->run->stage === Stage::CLEARING => 'Taking away the folders that are empty now…',
            is_null($current) => "{$doing}…",
            default => "{$doing} {$current}",
        };
    }

    public function problems(int $most): array
    {
        $problems = array_slice($this->run->failures(), -$most, preserve_keys: true);

        return array_reverse(array_map(fn (string|int $path, string $problem) => "{$path}: {$problem}", array_keys($problems), $problems));
    }

    public function isWorkingOn(Row $row): bool
    {
        return $this->run->isWorkingOn($row);
    }
}
