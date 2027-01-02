<?php

namespace App\Text\Searching;

/**
 * What is searched for, how, and what takes its place when it is replaced.
 */
readonly class Query
{
    /**
     * @param  bool  $isExpression  Takes the text as a Perl-compatible regular expression.
     * @param  bool  $wholeWords  Leaves out a match that begins or ends in the middle of a word.
     * @param  bool  $wraps  Goes on from the other end when one end is reached.
     */
    public function __construct(
        public string $text = '',
        public string $replacement = '',
        public bool $isExpression = false,
        public bool $matchesCase = false,
        public bool $wholeWords = false,
        public bool $wraps = true,
        public SearchedSides $sides = SearchedSides::BOTH,
    ) {}

    /**
     * A copy with the named parts changed.
     */
    public function with(string|bool|SearchedSides ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
