<?php

namespace App\Workspace;

use App\Folders\Alterations\Run;
use App\Folders\Row;
use App\Folders\Runs\Progress;
use App\Folders\Runs\Stage;

/**
 * Renaming, making or changing files and folders as the folder comparison shows it.
 */
class AlterationRun extends ShownRun
{
    public function __construct(public readonly Run $run) {}

    public function name(): string
    {
        return $this->run->work->title();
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

        return match (true) {
            $this->isOver() => $this->summary->line(),
            $this->run->stage === Stage::STOPPING => 'Stopping…',
            default => "{$this->run->work->doing()} ".($current ?? '…'),
        };
    }

    public function problems(int $most): array
    {
        return array_reverse(array_map(
            fn (array $failure) => ucfirst($failure[0]->side->word()).": {$failure[0]->alteration->path}: {$failure[1]}",
            array_slice($this->run->failures(), -$most),
        ));
    }

    public function isWorkingOn(Row $row): bool
    {
        return $this->run->isWorkingOn($row);
    }
}
