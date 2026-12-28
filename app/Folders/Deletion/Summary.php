<?php

namespace App\Folders\Deletion;

use App\Folders\Elapsed;

/**
 * What deleting a selection came to, and how long it took.
 */
readonly class Summary
{
    /**
     * @param  int  $done  Files, links and folders that are gone.
     * @param  int  $failed  Those that are still there.
     * @param  int  $total  How many there were to delete.
     * @param  float  $seconds  From the start to the end.
     * @param  bool  $toTrash  Whether they went to the system's trash.
     */
    public function __construct(
        public int $done,
        public int $failed,
        public int $total,
        public float $seconds,
        public bool $wasStopped,
        public bool $toTrash,
    ) {}

    public function line(): string
    {
        $past = $this->toTrash ? 'moved to the Trash' : 'deleted';
        $done = number_format($this->done).' of '.$this->items($this->total).($this->toTrash ? ' moved to the Trash.' : ' deleted.');
        $failed = $this->failed === 0 ? '' : ' '.number_format($this->failed).' could not be '.($this->toTrash ? 'moved there.' : 'deleted.');
        $time = Elapsed::line($this->seconds);

        return match (true) {
            $this->total === 0 => 'There was nothing to delete.',
            $this->wasStopped && $this->done + $this->failed === 0 => "Stopped before anything was {$past}.",
            $this->wasStopped => "Stopped after {$time}. {$done}{$failed}",
            $this->failed === 0 && $this->toTrash => "Successfully moved {$this->items($this->done)} to the Trash. Completed in {$time}.",
            $this->failed === 0 => "Successfully deleted {$this->items($this->done)}. Completed in {$time}.",
            default => "{$done}{$failed} Completed in {$time}.",
        };
    }

    private function items(int $count): string
    {
        return number_format($count).($count === 1 ? ' item' : ' items');
    }
}
