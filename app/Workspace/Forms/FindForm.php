<?php

namespace App\Workspace\Forms;

use App\Text\Searching\Pattern;
use App\Text\Searching\Query;
use App\Text\Searching\SearchFailed;

/**
 * What to search for, and what to put in its place.
 */
class FindForm implements Form
{
    /** Whether every match is to be replaced, and not the next one found. */
    public bool $replacesAll = false;

    /**
     * @param  Query  $query  What it begins with, which is what was searched for last.
     * @param  bool  $isReplacing  Whether it asks for a replacement too.
     */
    public function __construct(
        public Query $query,
        public readonly bool $isReplacing = false,
    ) {}

    public function problem(): ?string
    {
        if ($this->query->text === '') {
            return null;
        }

        try {
            new Pattern($this->isReplacing ? $this->query : $this->query->with(replacement: ''));

            return null;
        } catch (SearchFailed $reason) {
            return $reason->getMessage();
        }
    }

    public function canStart(): bool
    {
        return $this->query->text !== '' && is_null($this->problem());
    }
}
