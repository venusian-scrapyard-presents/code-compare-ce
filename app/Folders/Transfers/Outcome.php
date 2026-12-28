<?php

namespace App\Folders\Transfers;

/**
 * What became of one task: it is done, or the reason it is not. It is plain data, so a worker can hand it
 * back.
 */
readonly class Outcome
{
    /**
     * @param  string|null  $problem  Why it was not done, as the sentence to show.
     * @param  int|null  $size  Of the file that is at the target now; null for a folder.
     * @param  int|null  $modified  Its Unix time.
     */
    private function __construct(
        public ?string $problem = null,
        public ?int $size = null,
        public ?int $modified = null,
    ) {}

    public static function done(?int $size = null, ?int $modified = null): self
    {
        return new self(null, $size, $modified);
    }

    public static function failed(string $problem): self
    {
        return new self($problem);
    }

    public function isDone(): bool
    {
        return is_null($this->problem);
    }
}
