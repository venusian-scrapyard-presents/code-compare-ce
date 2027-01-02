<?php

namespace App\Folders\Sync;

use App\Folders\Elapsed;

/**
 * What making two folders alike came to.
 */
readonly class Summary
{
    public function __construct(
        public Direction $direction,
        public int $copied,
        public int $deleted,
        public int $failed,
        public float $seconds,
        public bool $wasStopped,
    ) {}

    public function line(): string
    {
        $items = fn (int $count) => number_format($count).($count === 1 ? ' item' : ' items');
        $done = implode(' and ', array_filter([
            $this->copied > 0 || $this->deleted === 0 ? "copied {$items($this->copied)}" : '',
            $this->deleted > 0 ? "deleted {$items($this->deleted)}" : '',
        ]));
        $failed = $this->failed === 0 ? '' : ' '.number_format($this->failed).' could not be done.';

        return "{$this->direction->title()}: ".($this->wasStopped ? 'stopped after it had ' : '')."{$done}.{$failed} ".($this->wasStopped ? 'Took' : 'Completed in').' '.Elapsed::line($this->seconds).'.';
    }
}
