<?php

namespace App\Folders;

use Closure;

/**
 * Pairs the entries of the same folder on both sides.
 *
 * The rules run in order, each on what the ones before it left over: the name, the name in either
 * Unicode form, and, when the settings ask for it, a file's name without its extension.
 */
class Pairing
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  Listing|null  $left  Null when the folder is not on that side.
     * @param  Listing|null  $right  Null when the folder is not on that side.
     * @return list<Pair>
     */
    public function pair(?Listing $left, ?Listing $right): array
    {
        $lefts = $left->entries ?? [];
        $rights = $right->entries ?? [];
        $pairs = [];

        if ($lefts && $rights) {
            $name = Listing::tellCaseApart($left, $right)
                ? fn (string $name) => $name
                : Names::withoutCase(...);

            $rules = [
                [PairedBy::NAME, $name],
                [PairedBy::UNICODE_FORM, fn (string $text) => $name(Names::composed($text))],
            ];

            if ($this->settings->ignoreExtensions) {
                $rules[] = [
                    PairedBy::NAME_WITHOUT_EXTENSION,
                    fn (string $text) => $name(Names::composed(Names::withoutExtension($text))),
                ];
            }

            foreach ($rules as [$by, $key]) {
                array_push($pairs, ...$this->match($lefts, $rights, $by, $key));
            }
        }

        foreach ($lefts as $entry) {
            $pairs[] = new Pair($entry, null);
        }

        foreach ($rights as $entry) {
            $pairs[] = new Pair(null, $entry);
        }

        return $pairs;
    }

    /**
     * Take out of both lists every pair one rule finds.
     *
     * @param  array<int, Entry>  $lefts
     * @param  array<int, Entry>  $rights
     * @param  Closure(string): string  $key
     * @return list<Pair>
     */
    private function match(array &$lefts, array &$rights, PairedBy $by, Closure $key): array
    {
        $candidates = $this->group($rights, $by, $key);
        $pairs = [];

        foreach ($this->group($lefts, $by, $key) as $group => $leftNames) {
            $rightNames = $candidates[$group] ?? [];
            $identical = array_intersect_key($leftNames, $rightNames);

            // Identical names pair first, then the rest in name order.
            $leftOrder = [...$identical, ...array_diff_key($leftNames, $identical)];
            $rightOrder = [...array_intersect_key($rightNames, $identical), ...array_diff_key($rightNames, $identical)];

            foreach (array_map(null, $leftOrder, $rightOrder) as [$leftIndex, $rightIndex]) {
                if (is_null($leftIndex) || is_null($rightIndex)) {
                    break;
                }

                $pairs[] = new Pair($lefts[$leftIndex], $rights[$rightIndex], $by);
                unset($lefts[$leftIndex], $rights[$rightIndex]);
            }
        }

        return $pairs;
    }

    /**
     * Index the entries a rule applies to by kind and compared name, each group in name order.
     *
     * @param  array<int, Entry>  $entries
     * @param  Closure(string): string  $key
     * @return array<string, array<string, int>>
     */
    private function group(array $entries, PairedBy $by, Closure $key): array
    {
        $groups = [];

        foreach ($entries as $index => $entry) {
            if ($by === PairedBy::NAME_WITHOUT_EXTENSION && $entry->kind !== EntryKind::FILE) {
                continue;
            }

            // The slash cannot be in a name, so it also keeps a numeric name from becoming a number.
            $groups[$entry->kind->name.'/'.$key($entry->name)]['/'.$entry->name] = $index;
        }

        foreach ($groups as &$names) {
            if (count($names) > 1) {
                ksort($names, SORT_STRING);
            }
        }

        return $groups;
    }
}
