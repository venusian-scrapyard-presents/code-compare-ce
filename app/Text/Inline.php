<?php

namespace App\Text;

use App\Text\Alignment\ShortestEdit;
use InvalidArgumentException;

/**
 * The differences inside one row, character by character. It is worked out for a row when the row
 * is to be drawn or searched, not for a whole file.
 */
readonly class Inline
{
    /**
     * @param  int  $limit  The most bytes of a line that are looked at. What a very long line has
     *                      beyond that is in no segment.
     */
    public function __construct(
        public Settings $settings = new Settings,
        public int $limit = 4_096,
    ) {}

    /**
     * The segments of a row, from its start to its end, the last one standing for the line endings.
     * Null stands for a side with no line in the row.
     *
     * @return list<Segment>
     */
    public function segments(?Line $left, ?Line $right): array
    {
        $only = $left ?? $right ?? throw new InvalidArgumentException('A row has a line on at least one side.');

        if (is_null($left) || is_null($right)) {
            return [...$this->alone($only, onLeft: is_null($right)), $this->ending($left, $right)];
        }

        $leftText = $left->start($this->limit);
        $rightText = $right->start($this->limit);

        return [
            ...($leftText === $rightText ? $this->same($leftText) : $this->changed($leftText, $rightText)),
            $this->ending($left, $right),
        ];
    }

    /**
     * The segments of a line with nothing opposite: each character is a difference by itself,
     * an important one when the character is important.
     *
     * @return list<Segment>
     */
    private function alone(Line $line, bool $onLeft): array
    {
        $segments = [];

        foreach ($this->settings->importance->spans($line->start($this->limit)) as $span) {
            $difference = $span->important ? Difference::IMPORTANT : Difference::UNIMPORTANT;

            $segments[] = $onLeft
                ? new Segment($difference, $span->start, $span->end, 0, 0, leftClass: $span->class)
                : new Segment($difference, 0, 0, $span->start, $span->end, rightClass: $span->class);
        }

        return $segments;
    }

    /**
     * The segments of two lines with the same text.
     *
     * @return list<Segment>
     */
    private function same(string $text): array
    {
        return array_map(
            fn (Span $span) => new Segment(Difference::SAME, $span->start, $span->end, $span->start, $span->end, $span->class, $span->class),
            $this->settings->importance->spans($text),
        );
    }

    /**
     * The segment for the endings of the two lines. It is a difference only when line endings are
     * compared and the two differ.
     */
    private function ending(?Line $left, ?Line $right): Segment
    {
        $differs = $this->settings->compareLineEndings
            && ! is_null($left) && ! is_null($right)
            && $left->ending !== $right->ending;

        return new Segment(
            $differs ? Difference::IMPORTANT : Difference::SAME,
            strlen($left->text ?? ''),
            strlen($left->text ?? ''),
            strlen($right->text ?? ''),
            strlen($right->text ?? ''),
            isLineEnding: true,
        );
    }

    /**
     * The segments of two lines whose texts differ.
     *
     * @return list<Segment>
     */
    private function changed(string $leftText, string $rightText): array
    {
        $numbers = [];
        $left = $this->characters($leftText, $numbers);
        $right = $this->characters($rightText, $numbers);
        $pairs = $this->pairs($left, $right);

        $leftOutcome = array_map(fn (bool $important) => $important ? Difference::IMPORTANT : Difference::UNIMPORTANT, $left['important']);
        $rightOutcome = array_map(fn (bool $important) => $important ? Difference::IMPORTANT : Difference::UNIMPORTANT, $right['important']);

        foreach ($pairs as [$mine, $theirs]) {
            $leftOutcome[$mine] = $rightOutcome[$theirs] = $left['units'][$mine] === $right['units'][$theirs]
                ? Difference::SAME
                : Difference::UNIMPORTANT;
        }

        $leftSmooth = $this->smoothed($leftOutcome, $left['token']);
        $rightSmooth = $this->smoothed($rightOutcome, $right['token']);

        foreach ($pairs as [$mine, $theirs]) {
            $leftSmooth[$mine] = $rightSmooth[$theirs] = $leftSmooth[$mine]->orStronger($rightSmooth[$theirs]);
        }

        return $this->gathered($left, $right, $pairs, $leftSmooth, $rightSmooth);
    }

    /**
     * A text as its characters, with what matching and marking need of each: `units` are the
     * characters; `keys` number the form a character matches by, which is the character, or its
     * folded form where letter case does not count; `token` numbers the span a character belongs
     * to; `at` is each character's position, with the end of the text last.
     *
     * @param  array<string|int, int>  $numbers  The number of every form met so far, shared by both sides.
     * @return array{units: list<string>, keys: list<int>, important: list<bool>, token: list<int>, class: list<CharacterClass>, at: list<int>}
     */
    private function characters(string $text, array &$numbers): array
    {
        $units = $keys = $important = $token = $class = $at = [];
        $position = 0;

        foreach ($this->settings->importance->spans($text) as $index => $span) {
            $part = substr($text, $span->start, $span->end - $span->start);
            $characters = mb_str_split($part, 1, 'UTF-8');
            $forms = $span->caseSensitive
                ? $characters
                : mb_str_split(mb_convert_case($part, MB_CASE_FOLD_SIMPLE, 'UTF-8'), 1, 'UTF-8');

            foreach ($characters as $offset => $character) {
                $units[] = $character;
                $keys[] = $numbers[$forms[$offset]] ??= count($numbers);
                $important[] = $span->important;
                $token[] = $index;
                $class[] = $span->class;
                $at[] = $position;
                $position += strlen($character);
            }
        }

        $at[] = $position;

        return compact('units', 'keys', 'important', 'token', 'class', 'at');
    }

    /**
     * The characters of the two sides that stand against each other, in order.
     *
     * Important characters are paired from the left for as long as they match, stepping over the
     * unimportant ones; those stepped over between two pairs are then matched among themselves.
     * From the first important characters that do not match, the rest of both lines is matched as
     * a whole.
     *
     * @return list<array{int, int}> A left character and its right character each.
     */
    private function pairs(array $left, array $right): array
    {
        $leftCount = count($left['units']);
        $rightCount = count($right['units']);
        $pairs = [];
        $mine = $theirs = $fromMine = $fromTheirs = 0;

        while (true) {
            while ($mine < $leftCount && ! $left['important'][$mine]) {
                $mine++;
            }

            while ($theirs < $rightCount && ! $right['important'][$theirs]) {
                $theirs++;
            }

            if ($mine === $leftCount || $theirs === $rightCount || $left['keys'][$mine] !== $right['keys'][$theirs]) {
                break;
            }

            array_push($pairs, ...$this->matched($left['keys'], $fromMine, $mine, $right['keys'], $fromTheirs, $theirs), ...[[$mine, $theirs]]);

            $fromMine = ++$mine;
            $fromTheirs = ++$theirs;
        }

        return [...$pairs, ...$this->matched($left['keys'], $fromMine, $leftCount, $right['keys'], $fromTheirs, $rightCount)];
    }

    /**
     * The pairs a shortest edit keeps between two stretches of characters.
     *
     * @param  list<int>  $left
     * @param  list<int>  $right
     * @return list<array{int, int}>
     */
    private function matched(array $left, int $from, int $to, array $right, int $otherFrom, int $otherTo): array
    {
        if ($from === $to || $otherFrom === $otherTo) {
            return [];
        }

        $pairs = [];

        foreach (ShortestEdit::kept(array_slice($left, $from, $to - $from), array_slice($right, $otherFrom, $otherTo - $otherFrom)) as [$at, $otherAt, $length]) {
            for ($offset = 0; $offset < $length; $offset++) {
                $pairs[] = [$from + $at + $offset, $otherFrom + $otherAt + $offset];
            }
        }

        return $pairs;
    }

    /**
     * The outcomes of one side after smoothing: a character that is the same or an unimportant
     * difference, and stands in one token between two characters that carry one stronger
     * difference, takes that difference.
     *
     * @param  list<Difference>  $outcomes
     * @param  list<int>  $token
     * @return list<Difference>
     */
    private function smoothed(array $outcomes, array $token): array
    {
        $smooth = $outcomes;

        for ($index = 1; $index < count($outcomes) - 1; $index++) {
            $before = $outcomes[$index - 1];

            if ($before === $outcomes[$index + 1]
                && $token[$index - 1] === $token[$index]
                && $token[$index + 1] === $token[$index]) {
                $smooth[$index] = $outcomes[$index]->orStronger($before);
            }
        }

        return $smooth;
    }

    /**
     * Gather the characters into segments. Paired characters go together while their outcome and
     * their classes stay the same. Characters with nothing opposite go together by outcome and
     * class, against an empty stretch where the other side stands.
     *
     * @param  list<array{int, int}>  $pairs
     * @param  list<Difference>  $leftOutcome
     * @param  list<Difference>  $rightOutcome
     * @return list<Segment>
     */
    private function gathered(array $left, array $right, array $pairs, array $leftOutcome, array $rightOutcome): array
    {
        $segments = [];
        $mine = $theirs = 0;
        $pairs[] = [count($left['units']), count($right['units'])];
        $last = count($pairs) - 1;

        for ($pair = 0; $pair <= $last; $pair++) {
            [$pairedMine, $pairedTheirs] = $pairs[$pair];

            while ($mine < $pairedMine) {
                $from = $mine++;

                while ($mine < $pairedMine && $leftOutcome[$mine] === $leftOutcome[$from] && $left['class'][$mine] === $left['class'][$from]) {
                    $mine++;
                }

                $segments[] = new Segment(
                    $leftOutcome[$from], $left['at'][$from], $left['at'][$mine], $right['at'][$theirs], $right['at'][$theirs],
                    leftClass: $left['class'][$from],
                );
            }

            while ($theirs < $pairedTheirs) {
                $from = $theirs++;

                while ($theirs < $pairedTheirs && $rightOutcome[$theirs] === $rightOutcome[$from] && $right['class'][$theirs] === $right['class'][$from]) {
                    $theirs++;
                }

                $segments[] = new Segment(
                    $rightOutcome[$from], $left['at'][$mine], $left['at'][$mine], $right['at'][$from], $right['at'][$theirs],
                    rightClass: $right['class'][$from],
                );
            }

            if ($pair === $last) {
                break;
            }

            while ($pair + 1 < $last
                && $pairs[$pair + 1][0] === $pairs[$pair][0] + 1
                && $pairs[$pair + 1][1] === $pairs[$pair][1] + 1
                && $leftOutcome[$pairs[$pair + 1][0]] === $leftOutcome[$pairedMine]
                && $left['class'][$pairs[$pair + 1][0]] === $left['class'][$pairedMine]
                && $right['class'][$pairs[$pair + 1][1]] === $right['class'][$pairedTheirs]) {
                $pair++;
            }

            $mine = $pairs[$pair][0] + 1;
            $theirs = $pairs[$pair][1] + 1;

            $segments[] = new Segment(
                $leftOutcome[$pairedMine], $left['at'][$pairedMine], $left['at'][$mine], $right['at'][$pairedTheirs], $right['at'][$theirs],
                $left['class'][$pairedMine], $right['class'][$pairedTheirs],
            );
        }

        return $segments;
    }
}
