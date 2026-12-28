<?php

namespace App\Folders;

/**
 * The tests on a pair that need only what a folder listing gives. No file is opened.
 *
 * Every test takes a pair with an entry on both sides.
 */
class QuickTests
{
    public function __construct(public readonly Settings $settings) {}

    public function sizesDiffer(Pair $pair): bool
    {
        return $this->settings->compareSizes && $pair->left->size !== $pair->right->size;
    }

    /**
     * Whether the names differ in case or form. Names paired without their extension always do, so
     * they are not tested.
     */
    public function namesDiffer(Pair $pair): bool
    {
        return $this->settings->compareNameCase
            && $pair->by !== PairedBy::NAME_WITHOUT_EXTENSION
            && $pair->left->name !== $pair->right->name;
    }

    /**
     * The side modified later, or null when the times count as equal. A missing time counts as equal.
     */
    public function newerSide(Pair $pair): ?Side
    {
        if (! $this->canCompareTimes($pair)) {
            return null;
        }

        $difference = (int) floor($pair->left->modified) - (int) floor($pair->right->modified);

        if ($this->isTolerated(abs($difference))) {
            return null;
        }

        return $difference > 0 ? Side::LEFT : Side::RIGHT;
    }

    /**
     * The side modified later without any tolerance, which is how links are compared.
     */
    public function newerSideExactly(Pair $pair): ?Side
    {
        if (! $this->canCompareTimes($pair)) {
            return null;
        }

        return match ($pair->left->modified <=> $pair->right->modified) {
            1 => Side::LEFT,
            -1 => Side::RIGHT,
            default => null,
        };
    }

    private function canCompareTimes(Pair $pair): bool
    {
        return $this->settings->compareTimes
            && ! is_null($pair->left->modified)
            && ! is_null($pair->right->modified);
    }

    private function isTolerated(int $seconds): bool
    {
        $tolerance = $this->settings->timeTolerance;

        if ($seconds <= $tolerance) {
            return true;
        }

        if ($this->settings->ignoreDaylightSaving && abs($seconds - 3600) <= $tolerance) {
            return true;
        }

        $pastTheHour = $seconds % 3600;

        return $this->settings->ignoreTimezones
            && $seconds < 86400
            && min($pastTheHour, 3600 - $pastTheHour) <= $tolerance;
    }
}
