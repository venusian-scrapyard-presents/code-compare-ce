<?php

namespace App\Folders\Alterations;

use Closure;
use InvalidArgumentException;

/**
 * Works out new names from old ones: by a mask, in which `*` and `?` stand for what differs between the names,
 * or by replacing what a regular expression finds.
 */
final class NewNames
{
    /**
     * What a number of names have in common, as a mask: how they begin and end, and between that a `?` for
     * each character when it is the same number in all of them, and otherwise a `*`. A single name is itself.
     *
     * @param  non-empty-list<string>  $names
     */
    public static function common(array $names): string
    {
        [$begin, $end] = self::shared($names);
        $name = mb_str_split($names[0]);
        $between = array_unique(array_map(fn (string $name) => mb_strlen($name) - $begin - $end, $names));
        $wild = count($between) === 1 ? str_repeat('?', $between[0]) : '*';

        return implode('', array_slice($name, 0, $begin)).$wild.implode('', array_slice($name, count($name) - $end));
    }

    /**
     * The names that a mask makes of others. What differs between the old names is what a wildcard keeps: each
     * `?` the next character of it, and a `*` all that is left of it.
     *
     * @param  non-empty-list<string>  $names
     * @return list<string> In the order of the old ones.
     */
    public static function byMask(array $names, string $mask): array
    {
        [$begin, $end] = self::shared($names);

        return array_map(function (string $name) use ($mask, $begin, $end): string {
            $differs = mb_str_split(mb_substr($name, $begin, mb_strlen($name) - $begin - $end));

            return implode('', array_map(function (string $character) use (&$differs): string {
                return match ($character) {
                    '?' => (string) array_shift($differs),
                    '*' => implode('', array_splice($differs, 0)),
                    default => $character,
                };
            }, mb_str_split($mask)));
        }, $names);
    }

    /**
     * The name with everything that a pattern finds in it replaced. `$1` is what its first group found.
     *
     * @throws InvalidArgumentException When the pattern is none.
     */
    public static function byPattern(string $name, string $pattern, string $replacement): string
    {
        $new = @preg_replace('~'.str_replace('~', '\~', $pattern).'~u', $replacement, $name);

        return $new ?? throw new InvalidArgumentException('This is no regular expression.');
    }

    /**
     * Why something cannot have a name, or null when it can.
     */
    public static function problemWith(string $name): ?string
    {
        return match (true) {
            trim($name) === '' => 'A name cannot be empty.',
            $name === '.', $name === '..' => 'This name stands for a folder already.',
            str_contains($name, '/') => 'A name cannot have a “/” in it.',
            str_contains($name, "\0") => 'A name cannot have such a character in it.',
            strlen($name) > 255 => 'This name is too long.',
            default => null,
        };
    }

    /**
     * How many characters all of some names begin with, and how many they end with besides those.
     *
     * @param  non-empty-list<string>  $names
     * @return array{int, int}
     */
    private static function shared(array $names): array
    {
        $all = array_map(mb_str_split(...), array_values(array_unique($names)));

        if (count($all) === 1) {
            return [count($all[0]), 0];
        }

        $least = min(array_map(count(...), $all));
        $isShared = fn (Closure $at): bool => count(array_unique(array_map($at, $all))) === 1;

        for ($begin = 0; $begin < $least && $isShared(fn (array $name) => $name[$begin]); $begin++);
        for ($end = 0; $end < $least - $begin && $isShared(fn (array $name) => $name[count($name) - 1 - $end]); $end++);

        return [$begin, $end];
    }
}
