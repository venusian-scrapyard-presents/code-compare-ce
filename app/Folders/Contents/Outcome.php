<?php

namespace App\Folders\Contents;

use App\Folders\ContentResult;

/**
 * What became of comparing one pair of files: a result, or the reason there is none. It is plain
 * data, so a worker can hand it back.
 */
readonly class Outcome
{
    /**
     * @param  ContentResult  $result  What the row shows. Not compared, when the pair changed meanwhile.
     * @param  Fallback|null  $fallback  Why the rules were not applied, when they were asked for.
     * @param  string|null  $problem  Why there is no result, as the sentence to show.
     * @param  bool  $hasChanged  Whether the pair changed while it was compared.
     */
    private function __construct(
        public ContentResult $result,
        public ?Fallback $fallback = null,
        public ?string $problem = null,
        public bool $hasChanged = false,
    ) {}

    public static function found(ContentResult $result, ?Fallback $fallback = null): self
    {
        return new self($result, $fallback);
    }

    /**
     * The files could not be compared, which says nothing about whether they match.
     */
    public static function failed(string $problem): self
    {
        return new self(ContentResult::NOT_COMPARABLE, problem: $problem);
    }

    /**
     * What was found belongs to files that are no longer there.
     */
    public static function changed(): self
    {
        return new self(ContentResult::NOT_COMPARED, problem: 'Changed while comparing.', hasChanged: true);
    }
}
