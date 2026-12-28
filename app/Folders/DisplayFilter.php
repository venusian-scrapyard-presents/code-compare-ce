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

    public function shows(Status $status): bool
    {
        return match ($status) {
            Status::NONE => false,
            Status::UNKNOWN => true,
            Status::SAME => $this !== self::DIFFERENCES,
            default => $this !== self::SAME,
        };
    }
}
