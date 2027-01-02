<?php

namespace App\Text\Alignment;

use App\Text\Importance;
use App\Text\Settings;
use Generator;

/**
 * How well two lines go together on one row, as a score. Lines that match score by their weights;
 * lines that do not, by the bytes they share, or by a fixed score when closeness matching is off or
 * differences are never aligned.
 */
readonly class Closeness
{
    private bool $bySimilarity;

    private Importance $unfolded;

    /**
     * @param  bool|null  $bySimilarity  Whether lines that do not match score by their shared bytes.
     *                                   Left out, the comparison's own setting decides.
     * @param  int  $widest  The longest marking of its bytes a line is given. Lines that would need
     *                       more have their shared bytes counted another way, with the same result.
     */
    public function __construct(
        private Input $input,
        ?bool $bySimilarity = null,
        private int $widest = 2_048,
    ) {
        $this->bySimilarity = ($bySimilarity ?? $input->settings->closenessMatching) && ! $input->settings->neverAlignDifferences;
        $this->unfolded = $input->settings->importance->with(caseSensitive: true);
    }

    /**
     * The closeness of two lines of text under the given settings.
     */
    public static function of(string $left, string $right, Settings $settings = new Settings): int
    {
        return new self(Input::ofTexts([$left], [$right], $settings))->between(0, 0);
    }

    /**
     * The closeness of a left line and a right line.
     */
    public function between(int $left, int $right): int
    {
        return $this->rows($left, $left + 1, $right, $right + 1)->current()[0];
    }

    /**
     * The closeness of every left line of a region and every right line of it. The rows come from
     * the last left line to the first, which is the order the gap filler reads them in, each under
     * the number of its left line and holding one score for each right line of the region.
     *
     * @param  int  $leftEnd  The left line after the last of the region.
     * @return Generator<int, list<int>>
     */
    public function rows(int $left, int $leftEnd, int $right, int $rightEnd): Generator
    {
        $this->input->left->reach($leftEnd);
        $this->input->right->reach($rightEnd);
        $tuning = $this->input->tuning;
        $ids = $this->input->right->ids;
        $weights = $this->input->right->weights;
        $lengths = $this->input->right->lengths;
        $fixed = match (true) {
            $this->input->settings->neverAlignDifferences => $tuning->neverAligned,
            ! $this->bySimilarity => $tuning->unmatched,
            default => null,
        };
        $farthest = $tuning->farthest;
        $nearest = $tuning->nearest;
        $emptySideNearest = $tuning->emptySideNearest;
        $bytes = null;

        for ($line = $leftEnd - 1; $line >= $left; $line--) {
            $id = $this->input->left->ids[$line];
            $length = $this->input->left->lengths[$line];
            $matched = $length === 0 ? $tuning->emptyMatch : 2 * $this->input->left->weights[$line];
            $scores = [];

            for ($other = $right; $other < $rightEnd; $other++) {
                if ($ids[$other] === $id) {
                    $scores[] = $length === 0 ? $matched : $matched + 2 * $weights[$other] - ($lengths[$other] === $length ? 0 : 1);

                    continue;
                }

                if (! is_null($fixed)) {
                    $scores[] = $fixed;

                    continue;
                }

                if (is_null($bytes)) {
                    [$bytes, $sizes, $otherBytes, $otherSizes, $marked] = $this->bytes($left, $leftEnd, $right, $rightEnd);
                }

                $mine = $sizes[$line - $left];
                $theirs = $otherSizes[$other - $right];

                if ($mine === 0 || $theirs === 0) {
                    $scores[] = max($farthest, min($emptySideNearest, -4 * ($mine + $theirs) - 1));

                    continue;
                }

                $shorter = $mine < $theirs ? $mine : $theirs;

                if (4 * (3 * $shorter - $mine - $theirs) - 1 <= $farthest) {
                    $scores[] = $farthest;

                    continue;
                }

                $shared = $marked
                    ? substr_count($bytes[$line - $left] & $otherBytes[$other - $right], "\1")
                    : count(array_intersect_key($bytes[$line - $left], $otherBytes[$other - $right]));
                $closeness = 3 * $shared - $mine - $theirs;

                $scores[] = $closeness > 0
                    ? intdiv($nearest * $closeness, $shorter)
                    : max($farthest, 4 * $closeness - 1);
            }

            yield $line => $scores;
        }
    }

    /**
     * The bytes of every line of a region that count for closeness, in a form that makes counting
     * the bytes two lines share one operation.
     *
     * The form is a marking when it stays short: one place for each occurrence of each byte that
     * any line of the region has, marked in a line that has that occurrence, so the marks two lines
     * have in common are the bytes they share, counted with repeats and regardless of order. When a
     * line repeats a byte so often that the marking would be too long, each line gets a key for
     * each occurrence of a byte instead, and the keys two lines share are counted.
     *
     * Given are the forms of the left lines, how many bytes each has, the same two for the right
     * lines, and whether the forms are markings.
     *
     * @return array{list<string|array<int, true>>, list<int>, list<string|array<int, true>>, list<int>, bool}
     */
    private function bytes(int $left, int $leftEnd, int $right, int $rightEnd): array
    {
        $counts = [
            $this->counts($this->input->left->texts($left, $leftEnd - $left)),
            $this->counts($this->input->right->texts($right, $rightEnd - $right)),
        ];
        $most = [];

        foreach ($counts as $side) {
            foreach ($side as $line) {
                foreach ($line as $byte => $times) {
                    $most[$byte] = max($most[$byte] ?? 0, $times);
                }
            }
        }

        $marked = array_sum($most) <= $this->widest;
        $form = $marked
            ? function (array $line) use ($most): string {
                $marks = '';

                foreach ($most as $byte => $places) {
                    $times = $line[$byte] ?? 0;
                    $marks .= str_repeat("\1", $times).str_repeat("\0", $places - $times);
                }

                return $marks;
            }
            : function (array $line): array {
                $keys = [];

                foreach ($line as $byte => $times) {
                    for ($occurrence = 0; $occurrence < $times; $occurrence++) {
                        $keys[$byte | $occurrence << 8] = true;
                    }
                }

                return $keys;
            };

        return [
            array_map($form, $counts[0]),
            array_map(array_sum(...), $counts[0]),
            array_map($form, $counts[1]),
            array_map(array_sum(...), $counts[1]),
            $marked,
        ];
    }

    /**
     * How often each byte occurs in what counts of each line: its important characters in their
     * own letter case, or all of the line when it has no important character.
     *
     * @param  list<string>  $texts
     * @return list<array<int, int>>
     */
    private function counts(array $texts): array
    {
        return array_map(function (string $text) {
            $important = $this->unfolded->importantText($text);

            return count_chars($important === '' ? $text : $important, 1);
        }, $texts);
    }
}
