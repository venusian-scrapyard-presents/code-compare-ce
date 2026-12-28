<?php

namespace App\Folders\Runs;

/**
 * How far a run has come. The totals stand from the moment every pair is known, and are 0 before.
 */
readonly class Progress
{
    /**
     * @param  int  $done  Pairs that are finished, those without a result included.
     * @param  int|null  $bytesDone  Bytes of both sides of those pairs; null when a size is not known.
     * @param  string|null  $current  The path, from the base folder, of the pair longest under way.
     * @param  int  $errors  Pairs that ended without a result.
     */
    public function __construct(
        public int $done,
        public int $total,
        public ?int $bytesDone,
        public ?int $bytesTotal,
        public ?string $current,
        public int $errors,
    ) {}

    /**
     * The part that is finished, from 0 to 1: of the bytes when every size is known, else of the pairs.
     */
    public function fraction(): float
    {
        return match (true) {
            $this->total === 0 => 0.0,
            is_null($this->bytesTotal) => (float) ($this->done / $this->total),
            default => (float) ($this->bytesDone / $this->bytesTotal),
        };
    }

    public function remaining(): int
    {
        return $this->total - $this->done;
    }
}
