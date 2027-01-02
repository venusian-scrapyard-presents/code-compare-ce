<?php

namespace App\Folders;

/**
 * Which statuses the view shows. A pair whose status is not known yet is always shown.
 */
enum DisplayFilter
{
    case ALL;
    case DIFFERENCES;
    case SAME;
    case NO_ORPHANS;
    case DIFFERENCES_NO_ORPHANS;
    case ORPHANS;
    case LEFT_NEWER;
    case LEFT_NEWER_AND_ORPHANS;
    case LEFT_ORPHANS;
    case RIGHT_NEWER;
    case RIGHT_NEWER_AND_ORPHANS;
    case RIGHT_ORPHANS;

    public function shows(Status $status): bool
    {
        return match ($status) {
            Status::NONE => false,
            Status::UNKNOWN => true,
            Status::SAME => in_array($this, [self::ALL, self::SAME, self::NO_ORPHANS], true),
            Status::DIFFERENT => $this->showsEveryDifference(),
            Status::LEFT_NEWER => $this->showsEveryDifference() || in_array($this, [self::LEFT_NEWER, self::LEFT_NEWER_AND_ORPHANS], true),
            Status::RIGHT_NEWER => $this->showsEveryDifference() || in_array($this, [self::RIGHT_NEWER, self::RIGHT_NEWER_AND_ORPHANS], true),
            Status::LEFT_ORPHAN => $this->showsEveryOrphan() || in_array($this, [self::LEFT_ORPHANS, self::LEFT_NEWER_AND_ORPHANS], true),
            Status::RIGHT_ORPHAN => $this->showsEveryOrphan() || in_array($this, [self::RIGHT_ORPHANS, self::RIGHT_NEWER_AND_ORPHANS], true),
        };
    }

    /**
     * Whether pairs that differ are shown, whichever side is newer.
     */
    private function showsEveryDifference(): bool
    {
        return in_array($this, [self::ALL, self::DIFFERENCES, self::NO_ORPHANS, self::DIFFERENCES_NO_ORPHANS], true);
    }

    private function showsEveryOrphan(): bool
    {
        return in_array($this, [self::ALL, self::DIFFERENCES, self::ORPHANS], true);
    }
}
