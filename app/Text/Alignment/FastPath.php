<?php

namespace App\Text\Alignment;

use Closure;
use Generator;

/**
 * The walk from the top that every mode but Myers starts with. Both files are read in step and
 * matching lines are paired, until two important lines do not match. Unimportant lines with no
 * counterpart are stepped over and wait; a region of waiting lines, and whatever is left when the
 * walk ends, is handed to the mode's own way of aligning.
 */
class FastPath
{
    /**
     * @param  Closure(int, int, int, int): iterable<Block>  $later  Aligns a region, given by the
     *                                                              first line and the line after
     *                                                              the last on each side.
     * @return Generator<int, Block>
     */
    public static function walk(Input $input, Closure $later): Generator
    {
        $leftIds = $input->left->ids;
        $rightIds = $input->right->ids;
        $leftImportant = $input->left->important;
        $rightImportant = $input->right->important;
        $stopAtOrphans = $input->settings->orphansAlwaysImportant;

        $left = $right = 0;
        $waitingLeft = $waitingRight = 0;
        $pairs = 0;

        while ($left < $input->left->count && $right < $input->right->count) {
            $matches = $leftIds[$left] === $rightIds[$right];
            $waiting = $waitingLeft < $left || $waitingRight < $right;

            if ($leftImportant[$left] !== $rightImportant[$right]) {
                if ($stopAtOrphans) {
                    break;
                }

                $leftImportant[$left] ? $right++ : $left++;

                continue;
            }

            if ($leftImportant[$left] && ! $matches) {
                break;
            }

            if (! $leftImportant[$left] && (! $matches || $waiting)) {
                $left++;
                $right++;

                continue;
            }

            if ($waiting) {
                if ($pairs > 0) {
                    yield Block::paired($waitingLeft - $pairs, $waitingRight - $pairs, $pairs);
                }

                yield from $later($waitingLeft, $left, $waitingRight, $right);

                $pairs = 0;
            }

            $pairs++;
            $waitingLeft = ++$left;
            $waitingRight = ++$right;
        }

        if ($pairs > 0) {
            yield Block::paired($waitingLeft - $pairs, $waitingRight - $pairs, $pairs);
        }

        yield from $later($waitingLeft, $input->left->count, $waitingRight, $input->right->count);
    }
}
