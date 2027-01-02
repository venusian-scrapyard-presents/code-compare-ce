<?php

namespace App\Folders\Alterations;

/**
 * What a run of alterations came to.
 */
readonly class Summary
{
    public function __construct(
        public Work $work,
        public int $done,
        public int $failed,
        public int $total,
        public bool $wasStopped,
    ) {}

    public function line(): string
    {
        $items = fn (int $count) => number_format($count).($count === 1 ? ' item' : ' items');
        $done = $this->work->done($this->done === $this->total ? $items($this->done) : number_format($this->done).' of '.$items($this->total)).'.';
        $failed = $this->failed === 0 ? '' : ' '.number_format($this->failed).' could not be done.';

        return ($this->wasStopped ? 'Stopped. ' : '').$done.$failed;
    }
}
