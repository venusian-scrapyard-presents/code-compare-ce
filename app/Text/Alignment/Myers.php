<?php

namespace App\Text\Alignment;

use Generator;

/**
 * Alignment by a shortest edit script over the whole of both files. Stretches the script keeps are
 * paired. Lines it removes and lines it adds in the same place make one changed block: they are
 * paired from the top and the rest are orphans, or, when differences are never aligned, the removed
 * lines come as one block and the added ones as the next. Nothing is handed over before the script
 * is whole.
 */
class Myers implements Aligner
{
    public function align(Input $input): Generator
    {
        $input->reachEnd();
        $kept = ShortestEdit::kept($input->left->ids, $input->right->ids);
        $kept[] = [$input->left->count, $input->right->count, 0];
        $left = $right = 0;

        foreach ($kept as [$keptLeft, $keptRight, $length]) {
            $removed = $keptLeft - $left;
            $added = $keptRight - $right;
            $paired = $input->settings->neverAlignDifferences ? 0 : min($removed, $added);

            if ($paired > 0) {
                yield Block::paired($left, $right, $paired);
            }

            if ($removed > $paired) {
                yield Block::leftOnly($left + $paired, $right + $paired, $removed - $paired);
            }

            if ($added > $paired) {
                yield Block::rightOnly($keptLeft, $right + $paired, $added - $paired);
            }

            if ($length > 0) {
                yield Block::paired($keptLeft, $keptRight, $length);
            }

            $left = $keptLeft + $length;
            $right = $keptRight + $length;
        }
    }
}
