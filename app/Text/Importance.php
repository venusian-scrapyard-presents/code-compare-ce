<?php

namespace App\Text;

/**
 * Which characters of a line count. The defaults are those of a new comparison.
 */
readonly class Importance
{
    /**
     * @param  bool  $caseSensitive  Whether letters that differ only in case are an important
     *                               difference. It is about everything but whitespace.
     */
    public function __construct(
        public bool $leadingWhitespace = false,
        public bool $embeddedWhitespace = false,
        public bool $trailingWhitespace = false,
        public bool $everythingElse = true,
        public bool $caseSensitive = true,
    ) {}

    /**
     * A copy with the named settings changed.
     */
    public function with(bool ...$changes): self
    {
        return new self(...[...get_object_vars($this), ...$changes]);
    }

    /**
     * The flags of every character of a line, as the spans that share them, from its start to its end.
     *
     * @return list<Span>
     */
    public function spans(string $text): array
    {
        $length = strlen($text);
        $spans = [];
        $position = 0;

        while ($position < $length) {
            $end = $position + strspn($text, " \t", $position);

            if ($end > $position) {
                $spans[] = match (true) {
                    $position === 0 => new Span($position, $end, CharacterClass::LEADING_WHITESPACE, $this->leadingWhitespace, false),
                    $end === $length => new Span($position, $end, CharacterClass::TRAILING_WHITESPACE, $this->trailingWhitespace, false),
                    default => new Span($position, $end, CharacterClass::EMBEDDED_WHITESPACE, $this->embeddedWhitespace, false),
                };
            } else {
                $end += strcspn($text, " \t", $position);
                $spans[] = new Span($position, $end, CharacterClass::OTHER, $this->everythingElse, $this->caseSensitive);
            }

            $position = $end;
        }

        return $spans;
    }

    /**
     * The important characters of a line, joined, in one letter case when case does not count. Two
     * lines have no important difference exactly when these are equal.
     *
     * Folding can change how many bytes a character takes, so positions in it mean nothing.
     */
    public function importantText(string $text): string
    {
        [$leading, $middle, $trailing] = $this->divide($text);

        if (! $this->embeddedWhitespace) {
            $middle = str_replace([' ', "\t"], '', $middle);
        }

        if (! $this->everythingElse) {
            $middle = preg_replace('/[^ \t]++/', '', $middle);
        } elseif (! $this->caseSensitive) {
            $middle = mb_convert_case($middle, MB_CASE_FOLD_SIMPLE, 'UTF-8');
        }

        return ($this->leadingWhitespace ? $leading : '').$middle.($this->trailingWhitespace ? $trailing : '');
    }

    /**
     * Take the leading and the trailing whitespace off a line.
     *
     * @return array{string, string, string}
     */
    private function divide(string $text): array
    {
        $start = strspn($text, " \t");
        $rest = substr($text, $start);
        $middle = rtrim($rest, " \t");

        return [substr($text, 0, $start), $middle, substr($rest, strlen($middle))];
    }
}
