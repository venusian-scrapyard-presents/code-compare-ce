<?php

namespace App\Folders\Transfers;

use App\Folders\Elapsed;

/**
 * What copying or moving a selection came to, and how long it took.
 */
readonly class Summary
{
    /**
     * @param  int  $done  Files, links and folders that are on the other side now as they should be.
     * @param  int  $failed  Those that could not be done.
     * @param  int  $total  How many there were to do.
     * @param  float  $seconds  From the start to the end.
     */
    public function __construct(
        public Action $action,
        public int $done,
        public int $failed,
        public int $total,
        public float $seconds,
        public bool $wasStopped,
    ) {}

    public function line(): string
    {
        $past = $this->action->past();
        $done = ucfirst($past).' '.number_format($this->done).' of '.$this->items($this->total).'.';
        $failed = $this->failed === 0 ? '' : ' '.number_format($this->failed)." could not be {$past}.";
        $time = Elapsed::line($this->seconds);

        return match (true) {
            $this->total === 0 => "There was nothing to {$this->action->verb()}.",
            $this->wasStopped && $this->done + $this->failed === 0 => "Stopped before anything was {$past}.",
            $this->wasStopped => "Stopped after {$time}. {$done}{$failed}",
            $this->failed === 0 => "Successfully {$past} {$this->items($this->done)}. Completed in {$time}.",
            default => "{$done}{$failed} Completed in {$time}.",
        };
    }

    private function items(int $count): string
    {
        return number_format($count).($count === 1 ? ' item' : ' items');
    }
}
