<?php

namespace App\Text\Alignment;

use App\Text\Importance;
use App\Text\LineKey;

/**
 * What aligning knows of the lines of one side, worked out once for each line.
 *
 * A line's number stands for its key text: two lines match exactly when their numbers are equal.
 * The numbers are given by looking the key text itself up, so equal numbers always mean equal text.
 */
readonly class Lines
{
    /**
     * @param  list<string>  $texts  The raw text of each line.
     * @param  list<int>  $ids  The number of each line's key text.
     * @param  list<bool>  $important  Whether each line has an important character.
     * @param  list<int>  $weights  What a match of each line is worth.
     * @param  list<int>  $lengths  How many characters each line has.
     * @param  list<int>  $weightBefore  The weights of all lines before each line, added up, with
     *                                   one more entry for the end.
     */
    private function __construct(
        public array $texts,
        public array $ids,
        public array $important,
        public array $weights,
        public array $lengths,
        public array $weightBefore,
        public int $count,
        public int $heaviest,
    ) {}

    /**
     * @param  list<string>  $texts
     * @param  array<string|int, int>  $numbers  The number of every key text met so far, shared by
     *                                           both sides of a comparison.
     */
    public static function of(array $texts, Importance $importance, array &$numbers): self
    {
        $ids = $important = $weights = $lengths = [];
        $weightBefore = [0];
        $total = $heaviest = 0;

        foreach ($texts as $text) {
            $key = LineKey::of($text, $importance);

            $ids[] = $numbers[$key->text] ??= count($numbers);
            $important[] = $key->isImportant;
            $weights[] = $key->weight;
            $lengths[] = mb_strlen($text, 'UTF-8');
            $weightBefore[] = $total += $key->weight;
            $heaviest = max($heaviest, $key->weight);
        }

        return new self($texts, $ids, $important, $weights, $lengths, $weightBefore, count($texts), $heaviest);
    }

    /**
     * The weights of a stretch of lines, added up.
     */
    public function weight(int $from, int $count): int
    {
        return $this->weightBefore[$from + $count] - $this->weightBefore[$from];
    }
}
