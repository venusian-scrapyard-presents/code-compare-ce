<?php

namespace App\Text\Alignment;

use Generator;

/**
 * The standard alignment: the walk from the top, then window after window, each filled between its anchors.
 */
class Standard implements Aligner
{
    public function align(Input $input): Generator
    {
        yield from self::inParts(
            $input,
            fn (Input $part) => new Windows($part, new GapFiller($part, new Closeness($part)), $part->settings->skewTolerance),
        );
    }

    /**
     * Align with windows, and begin anew with the lines that are left each time many were aligned. Neither the walk
     * nor the windows look back, so the rows are the same, and the tables of the lines that are done are let go of.
     *
     * @param  callable(Input): Windows  $windowsOf
     * @return Generator<int, Block>
     */
    public static function inParts(Input $input, callable $windowsOf): Generator
    {
        $left = $right = 0;
        $isWalking = true;

        while (true) {
            unset($part, $windows, $blocks);
            $part = $input->from($left, $right);
            $windows = $windowsOf($part);
            $blocks = $isWalking
                ? FastPath::walk($part, $windows->align(...), mayStop: true)
                : $windows->align(0, $part->left->count, 0, $part->right->count, mayStop: true);

            foreach ($blocks as $block) {
                yield $left + $right > 0 ? new Block($block->kind, $block->left + $left, $block->right + $right, $block->count) : $block;
            }

            if (is_null($stop = $blocks->getReturn())) {
                return;
            }

            [$left, $right, $isWalking] = [$left + $stop[0], $right + $stop[1], $stop[2]];
        }
    }
}
