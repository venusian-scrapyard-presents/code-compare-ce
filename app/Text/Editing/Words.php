<?php

namespace App\Text\Editing;

/**
 * The pieces of a line that word commands work on: a word of letters, digits and `_`, a run of
 * whitespace, or a single symbol. Places are byte offsets into the line's text.
 */
class Words
{
    /**
     * The piece at a place, as its start and end. A place that touches a word means that word;
     * otherwise it means what follows it, or at the end of the line what stands before it.
     *
     * @return array{int, int}
     */
    public static function at(string $text, int $offset): array
    {
        $before = $after = [$offset, $offset];

        foreach (self::pieces($text) as [$piece, $start]) {
            $end = $start + strlen($piece);

            if ($start < $offset && $offset <= $end) {
                $before = [$start, $end];
            }

            if ($start <= $offset && $offset < $end) {
                $after = [$start, $end];
            }
        }

        $touchesWord = ! self::isWord($text, $after) && self::isWord($text, $before);

        return $touchesWord || $offset === strlen($text) ? $before : $after;
    }

    /**
     * The piece the character at a place belongs to, as its start and end. At the end of the line it is
     * the last piece.
     *
     * @return array{int, int}
     */
    public static function under(string $text, int $offset): array
    {
        $found = [0, 0];

        foreach (self::pieces($text) as [$piece, $start]) {
            $found = [$start, $start + strlen($piece)];

            if ($offset < $found[1]) {
                break;
            }
        }

        return $found;
    }

    /**
     * Where the word or symbol before a place starts, passing whitespace that lies between.
     */
    public static function startBefore(string $text, int $offset): int
    {
        $pieces = self::pieces(rtrim(substr($text, 0, $offset), " \t"));

        return $pieces === [] ? 0 : $pieces[array_key_last($pieces)][1];
    }

    /**
     * Where the word or symbol after a place ends, passing whitespace that lies between.
     */
    public static function endAfter(string $text, int $offset): int
    {
        $start = $offset + strspn($text, " \t", $offset);
        $pieces = self::pieces(substr($text, $start));

        return $start + strlen($pieces[0][0] ?? '');
    }

    /**
     * Where the character before a place starts, taking a letter with its accents or a joined
     * emoji as the one character it looks like.
     */
    public static function characterBefore(string $text, int $offset): int
    {
        return preg_match('/\X\z/u', substr($text, 0, $offset), $match) === 1 ? $offset - strlen($match[0]) : 0;
    }

    /**
     * Where the character after a place ends.
     */
    public static function characterAfter(string $text, int $offset): int
    {
        return preg_match('/\G\X/u', $text, $match, 0, $offset) === 1 ? $offset + strlen($match[0]) : $offset;
    }

    /**
     * @return list<array{string, int}> Each piece and where it starts.
     */
    private static function pieces(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}\p{M}_]++|[ \t]++|\X/u', $text, $matches, PREG_OFFSET_CAPTURE);

        return $matches[0];
    }

    /**
     * @param  array{int, int}  $place
     */
    private static function isWord(string $text, array $place): bool
    {
        return preg_match('/\A[\p{L}\p{N}\p{M}_]/u', substr($text, $place[0], $place[1] - $place[0])) === 1;
    }
}
