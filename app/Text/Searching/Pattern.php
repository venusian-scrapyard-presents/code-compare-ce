<?php

namespace App\Text\Searching;

use App\Text\Editing\Words;

/**
 * A query made ready to go over lines. Places are byte offsets into a line, and a match lies within one line and
 * has at least one character.
 */
readonly class Pattern
{
    private string $expression;

    /**
     * @throws SearchFailed when the text is no expression, or what it is replaced with is not one line
     */
    public function __construct(private Query $query)
    {
        if ($query->text === '') {
            throw new SearchFailed('There is nothing to search for.');
        }

        $text = $query->isExpression ? $query->text : preg_quote($query->text);
        // A place that is not between two characters of a word, as words are for the editing commands.
        $edge = '(?:(?<![\p{L}\p{N}\p{M}_])|(?![\p{L}\p{N}\p{M}_]))';
        $text = $query->wholeWords ? "{$edge}(?:{$text}){$edge}" : $text;

        // The delimiter is a character nobody types, and one that is there all the same is written as its number.
        $this->expression = "\x01".str_replace("\x01", '\x01', $text)."\x01u".($query->matchesCase ? '' : 'i');
        $this->refuseUnlessValid();

        if (strpbrk($query->replacement, "\r\n") !== false
            || ($query->isExpression && preg_match('/(?<!\\\\)(?:\\\\\\\\)*\\\\[nr]/', $query->replacement) === 1)) {
            throw new SearchFailed('What is put in cannot hold a line break.');
        }
    }

    /**
     * The first match that begins at a place or after it, as its start and end.
     *
     * @return array{int, int}|null
     */
    public function first(string $text, int $from = 0): ?array
    {
        $groups = $this->match($text, $from);

        return $groups === [] ? null : [$groups[0][1], $groups[0][1] + strlen($groups[0][0])];
    }

    /**
     * The last match that ends at a place or before it.
     *
     * @return array{int, int}|null
     */
    public function last(string $text, int $until = PHP_INT_MAX): ?array
    {
        $found = null;
        $at = 0;

        while (! is_null($next = $this->first($text, $at)) && $next[1] <= $until) {
            [$found, $at] = [$next, $next[1]];
        }

        return $found;
    }

    /**
     * What takes the place of a stretch of a line, or null when that stretch is no match.
     */
    public function replacementOf(string $text, int $start, int $end): ?string
    {
        $groups = $this->match($text, $start);

        return $groups === [] || $groups[0][1] !== $start || $start + strlen($groups[0][0]) !== $end ? null : $this->filled($groups);
    }

    public function countIn(string $text): int
    {
        if (($count = preg_match_all($this->expression, $text, $found)) === false) {
            throw self::tooCostly();
        }

        return $count === 0 ? 0 : count(array_filter($found[0], fn (string $match) => $match !== ''));
    }

    /**
     * A line with every match replaced.
     */
    public function replaceIn(string $text): string
    {
        return preg_replace_callback(
            $this->expression, fn (array $groups) => $groups[0][0] === '' ? '' : $this->filled($groups), $text, flags: PREG_OFFSET_CAPTURE,
        ) ?? throw self::tooCostly();
    }

    /**
     * The replacement with what the groups of a match stand for. Only an expression has any: `$1`, `${1}` and `\1`,
     * with 0 for all of the match, `\t` for a tab, and `\\` and `\$` for the character itself.
     *
     * @param  array<int|string, array{string, int}>  $groups
     */
    private function filled(array $groups): string
    {
        return ! $this->query->isExpression ? $this->query->replacement : preg_replace_callback(
            '/\\\\([\\\\$t])|\$\{(\d{1,2})\}|[$\\\\](\d{1,2})/',
            fn (array $part) => match ($part[1]) {
                't' => "\t",
                '\\', '$' => $part[1],
                default => $groups[(int) (($part[2] ?? '') !== '' ? $part[2] : $part[3])][0] ?? '',
            },
            $this->query->replacement,
        );
    }

    /**
     * @return array<int|string, array{string, int}> The groups with where they begin. None when nothing matches.
     */
    private function match(string $text, int $from): array
    {
        while (($found = preg_match($this->expression, $text, $groups, PREG_OFFSET_CAPTURE, $from)) === 1) {
            if ($groups[0][0] !== '') {
                return $groups;
            }

            // An expression that is content with nothing may still have something further on.
            if ($groups[0][1] >= strlen($text)) {
                return [];
            }

            $from = Words::characterAfter($text, $groups[0][1]);
        }

        return $found === false ? throw self::tooCostly() : [];
    }

    private function refuseUnlessValid(): void
    {
        $problem = '';
        set_error_handler(function (int $level, string $message) use (&$problem): bool {
            $problem = preg_replace('/^.*(?:Compilation failed|Internal error): | at offset \d+$/', '', $message);

            return true;
        });

        try {
            $isValid = preg_match($this->expression, '') !== false;
        } finally {
            restore_error_handler();
        }

        if (! $isValid) {
            throw new SearchFailed(rtrim("This is no regular expression: {$problem}", ': ').'.');
        }
    }

    private static function tooCostly(): SearchFailed
    {
        return new SearchFailed('This expression takes too long on a line of the text.');
    }
}
