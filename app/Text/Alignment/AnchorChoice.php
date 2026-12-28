<?php

namespace App\Text\Alignment;

/**
 * Chooses, among the runs of matching lines found in a window, the ones the alignment is hung on.
 */
class AnchorChoice
{
    /**
     * Take the candidates by rank. Every run taken clears the weaker ones out of its way: they stay,
     * are cut back or are dropped.
     *
     * @param  list<Run>  $candidates
     * @param  Lines  $weights  The side whose weights score a run.
     * @return list<Run> The anchors, in the order of the files.
     */
    public static function choose(array $candidates, Lines $weights, Tuning $tuning): array
    {
        $chosen = [];

        while ($candidates !== []) {
            $best = array_reduce(
                $candidates,
                fn (?Run $best, Run $run) => is_null($best) || $run->outranks($best) ? $run : $best,
            );
            $chosen[] = $best;
            $candidates = self::clearOf($best, array_filter($candidates, fn (Run $run) => $run !== $best), $weights, $tuning);
        }

        usort($chosen, fn (Run $one, Run $other) => $one->left <=> $other->left);

        return $chosen;
    }

    /**
     * What is left of weaker runs beside a chosen one.
     *
     * @param  array<Run>  $runs
     * @return list<Run>
     */
    public static function clearOf(Run $chosen, array $runs, Lines $weights, Tuning $tuning): array
    {
        $left = [];

        foreach ($runs as $run) {
            $run = self::beside($chosen, $run, $weights, $tuning);

            if (! is_null($run)) {
                $left[] = $run;
            }
        }

        return $left;
    }

    /**
     * What is left of a weaker run beside a chosen one. A run wholly before or wholly after the
     * chosen one on both sides stays as it is. One that reaches into the chosen run with its tail
     * or its head only is cut back to the part that is clear, and must still score as an anchor.
     * One that has pairs before and after the chosen run crosses it, and one with no pair clear of
     * it lies inside it: both are dropped.
     */
    public static function beside(Run $chosen, Run $run, Lines $weights, Tuning $tuning): ?Run
    {
        $before = min($run->length, $chosen->left - $run->left, $chosen->right - $run->right);
        $cut = max(0, $chosen->leftEnd() - $run->left, $chosen->rightEnd() - $run->right);
        $after = $run->length - $cut;

        if ($before === $run->length || $cut === 0) {
            return $run;
        }

        if ($before > 0 === $after > 0) {
            return null;
        }

        $trimmed = $before > 0
            ? Run::of($run->left, $run->right, $before, $weights)
            : Run::of($run->left + $cut, $run->right + $cut, $after, $weights);

        return $trimmed->score > $tuning->anchorAbove ? $trimmed : null;
    }
}
