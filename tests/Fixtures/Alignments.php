<?php

namespace Tests\Fixtures;

use App\Text\Alignment\Block;
use App\Text\Alignment\Input;
use App\Text\Settings;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Alignments of lines given as plain text, in the shapes the tests read them in, and files made up
 * from a seed so that a failure can be run again.
 */
class Alignments
{
    /**
     * @param  list<string>  $left
     * @param  list<string>  $right
     * @return list<Block>
     */
    public static function blocks(array $left, array $right, Settings $settings = new Settings): array
    {
        return iterator_to_array($settings->alignment->aligner()->align(Input::ofTexts($left, $right, $settings)), false);
    }

    /**
     * The rows as pairs of line numbers, null for a gap.
     *
     * @param  list<string>  $left
     * @param  list<string>  $right
     * @return list<array{int|null, int|null}>
     */
    public static function rows(array $left, array $right, Settings $settings = new Settings): array
    {
        return array_merge(...array_map(fn (Block $block) => $block->rows(), self::blocks($left, $right, $settings)), ...[[]]);
    }

    /**
     * The rows as pairs of texts, null for a gap.
     *
     * @param  list<string>  $left
     * @param  list<string>  $right
     * @return list<array{string|null, string|null}>
     */
    public static function texts(array $left, array $right, Settings $settings = new Settings): array
    {
        return array_map(
            fn (array $row) => [is_null($row[0]) ? null : $left[$row[0]], is_null($row[1]) ? null : $right[$row[1]]],
            self::rows($left, $right, $settings),
        );
    }

    /**
     * The rows that are not a pair of lines with the same text, as pairs of texts.
     *
     * @param  list<string>  $left
     * @param  list<string>  $right
     * @return list<array{string|null, string|null}>
     */
    public static function differences(array $left, array $right, Settings $settings = new Settings): array
    {
        return array_values(array_filter(self::texts($left, $right, $settings), fn (array $row) => $row[0] !== $row[1]));
    }

    /**
     * How many rows of each kind the blocks have, such as `paired 3`.
     *
     * @param  list<Block>  $blocks
     * @return list<string>
     */
    public static function shape(array $blocks): array
    {
        return array_map(fn (Block $block) => strtolower($block->kind->name).' '.$block->count, $blocks);
    }

    /**
     * What is wrong with a list of blocks as an alignment of so many lines, or null when every
     * line of each side is in it exactly once and in order.
     *
     * @param  list<Block>  $blocks
     */
    public static function fault(array $blocks, int $leftCount, int $rightCount): ?string
    {
        $left = $right = 0;

        foreach ($blocks as $index => $block) {
            if ($block->count < 1) {
                return "block {$index} is empty";
            }

            if ($block->left !== $left || $block->right !== $right) {
                return "block {$index} starts at {$block->left} and {$block->right}, not at {$left} and {$right}";
            }

            $left += $block->leftCount();
            $right += $block->rightCount();
        }

        return $left === $leftCount && $right === $rightCount
            ? null
            : "the blocks hold {$left} and {$right} lines, not {$leftCount} and {$rightCount}";
    }

    /**
     * So many different important lines, such as `load1();`, `load2();`.
     *
     * @return list<string>
     */
    public static function lines(string $name, int $count): array
    {
        return array_map(fn (int $number) => "{$name}{$number}();", range(1, $count));
    }

    /**
     * Two lists of the same length as one, taking a line from each in turn.
     *
     * @param  list<string>  $one
     * @param  list<string>  $other
     * @return list<string>
     */
    public static function interleaved(array $one, array $other): array
    {
        return array_merge(...array_map(null, $one, $other));
    }

    public static function seeded(int $seed): Randomizer
    {
        return new Randomizer(new Mt19937($seed));
    }

    /**
     * A file of made-up lines. The fewer different lines there are to draw from, the more of them
     * repeat; some are blank, some indented.
     *
     * @return list<string>
     */
    public static function randomLines(Randomizer $random, int $most = 40, int $different = 12): array
    {
        $lines = [];

        for ($count = $random->getInt(0, $most); $count > 0; $count--) {
            $lines[] = match ($random->getInt(0, 9)) {
                0 => '',
                1 => str_repeat(' ', $random->getInt(1, 3)),
                2 => "\t".'$value'.$random->getInt(0, $different).' = '.$random->getInt(0, 3).';',
                default => '$value'.$random->getInt(0, $different).' = '.$random->getInt(0, 3).';',
            };
        }

        return $lines;
    }

    /**
     * A copy of a file with some lines taken out, put in or changed.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    public static function edited(Randomizer $random, array $lines, int $edits = 4): array
    {
        for (; $edits > 0; $edits--) {
            $at = $random->getInt(0, count($lines));

            match ($random->getInt(0, 3)) {
                0 => array_splice($lines, $at, 1),
                1 => array_splice($lines, $at, 0, ['inserted('.$random->getInt(0, 99).');']),
                2 => array_splice($lines, $at, 0, ['']),
                default => array_splice($lines, $at, 1, ['changed('.$random->getInt(0, 99).');']),
            };
        }

        return $lines;
    }
}
