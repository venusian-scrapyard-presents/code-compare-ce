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
     * @param  bool  $mayStop  Whether to stop once many lines are done. What is returned then is the first line that
     *                         is left on each side, and whether the walk goes on there.
     * @return Generator<int, Block, mixed, array{int, int, bool}|null>
     */
    public static function walk(Input $input, Closure $later, bool $mayStop = false): Generator
    {
        $stopAtOrphans = $input->settings->orphansAlwaysImportant;

        $left = $right = 0;
        $waitingLeft = $waitingRight = 0;
        $pairs = 0;

        $reachedLeft = $reachedRight = 0;

        while ($left < $input->left->count && $right < $input->right->count) {
            if ($left >= $reachedLeft || $right >= $reachedRight) {
                // The lists are let go of while they grow, or they would be copied each time.
                $leftIds = $rightIds = $leftImportant = $rightImportant = [];
                $input->left->reach($left + 4_096);
                $input->right->reach($right + 4_096);
                [$reachedLeft, $reachedRight] = [$input->left->reached, $input->right->reached];
                [$leftIds, $rightIds] = [$input->left->ids, $input->right->ids];
                [$leftImportant, $rightImportant] = [$input->left->important, $input->right->important];

                $isSettled = $waitingLeft === $left && $waitingRight === $right;

                // What was paired so far can be shown already.
                if ($pairs > 0 && $isSettled) {
                    yield Block::paired($waitingLeft - $pairs, $waitingRight - $pairs, $pairs);
                    $pairs = 0;
                }

                if ($mayStop && $isSettled && $left + $right >= 2 * $input->tuning->linesAtATime) {
                    return [$left, $right, true];
                }
            }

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

                $leftIds = $rightIds = $leftImportant = $rightImportant = [];

                yield from $later($waitingLeft, $left, $waitingRight, $right);

                [$reachedLeft, $reachedRight] = [$input->left->reached, $input->right->reached];
                [$leftIds, $rightIds] = [$input->left->ids, $input->right->ids];
                [$leftImportant, $rightImportant] = [$input->left->important, $input->right->important];

                $pairs = 0;
            }

            $pairs++;
            $waitingLeft = ++$left;
            $waitingRight = ++$right;
        }

        if ($pairs > 0) {
            yield Block::paired($waitingLeft - $pairs, $waitingRight - $pairs, $pairs);
        }

        $leftIds = $rightIds = $leftImportant = $rightImportant = [];

        return yield from $later($waitingLeft, $input->left->count, $waitingRight, $input->right->count, $mayStop);
    }
}
