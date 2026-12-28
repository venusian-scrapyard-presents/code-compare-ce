<?php

namespace App\Text\Editing;

use App\Text\Document;
use App\Text\Line;

/**
 * A stretch of lines of one side as it was and as an edit made it. Both are empty for a side the
 * edit did not touch.
 */
readonly class LineChange
{
    /**
     * @param  int  $first  The number of the stretch's first line.
     * @param  list<Line>  $before
     * @param  list<Line>  $after
     */
    public function __construct(
        public int $first,
        public array $before,
        public array $after,
    ) {}

    public function isNone(): bool
    {
        return $this->before === [] && $this->after === [];
    }

    /**
     * By how many lines the side became longer.
     */
    public function growth(): int
    {
        return count($this->after) - count($this->before);
    }

    public function apply(Document $document): void
    {
        if (! $this->isNone()) {
            $document->splice($this->first, count($this->before), $this->after);
        }
    }

    public function revert(Document $document): void
    {
        if (! $this->isNone()) {
            $document->splice($this->first, count($this->after), $this->before);
        }
    }

    /**
     * This change and a later one of the very same lines as one, or null when they are not the same.
     */
    public function with(self $next): ?self
    {
        if ($this->isNone() && $next->isNone()) {
            return $this;
        }

        return $this->first === $next->first && $this->after === $next->before && ! $next->isNone()
            ? new self($this->first, $this->before, $next->after)
            : null;
    }
}
