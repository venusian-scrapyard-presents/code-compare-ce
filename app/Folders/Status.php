<?php

namespace App\Folders;

/**
 * How the two sides of a pair relate. A folder has a set of these, one for each found beneath it.
 */
enum Status: int
{
    case UNKNOWN = 0;
    case SAME = 1;
    case LEFT_NEWER = 2;
    case RIGHT_NEWER = 3;
    case DIFFERENT = 4;
    case LEFT_ORPHAN = 5;
    case RIGHT_ORPHAN = 6;

    /** Excluded by the name filter on every side it exists on. */
    case NONE = 7;

    /**
     * The status of anything but a folder. The first rule that applies decides, so a later time
     * outranks a difference in contents or size.
     */
    public static function ofPair(Pair $pair, ContentResult $content, QuickTests $quick): self
    {
        if (! is_null($side = $pair->onlySide())) {
            return self::orphan($side);
        }

        if ($pair->kind() === EntryKind::LINK) {
            return self::ofLinks($pair, $quick);
        }

        if ($content->isMatch() && $quick->settings->overrideQuickTests) {
            return self::SAME;
        }

        if ($content === ContentResult::UNIMPORTANT_DIFFERENCES && $quick->settings->ignoreUnimportant) {
            return self::SAME;
        }

        if (! is_null($side = $quick->newerSide($pair))) {
            return self::newer($side);
        }

        return $content->isDifference() || $quick->sizesDiffer($pair) || $quick->namesDiffer($pair)
            ? self::DIFFERENT
            : self::SAME;
    }

    public static function orphan(Side $side): self
    {
        return $side === Side::LEFT ? self::LEFT_ORPHAN : self::RIGHT_ORPHAN;
    }

    private static function newer(Side $side): self
    {
        return $side === Side::LEFT ? self::LEFT_NEWER : self::RIGHT_NEWER;
    }

    private static function ofLinks(Pair $pair, QuickTests $quick): self
    {
        if ($pair->left->target === $pair->right->target) {
            return $quick->namesDiffer($pair) ? self::DIFFERENT : self::SAME;
        }

        $side = $quick->newerSideExactly($pair);

        return is_null($side) ? self::DIFFERENT : self::newer($side);
    }
}
