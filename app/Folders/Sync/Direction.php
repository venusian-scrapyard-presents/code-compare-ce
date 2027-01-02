<?php

namespace App\Folders\Sync;

use App\Folders\Side;
use App\Folders\Status;

/**
 * How two folders are made alike. An update copies what is newer or missing and takes nothing away. A mirror
 * makes one side what the other is, which also deletes what only that side has.
 */
enum Direction
{
    case UPDATE_RIGHT;
    case UPDATE_LEFT;
    case UPDATE_BOTH;
    case MIRROR_RIGHT;
    case MIRROR_LEFT;

    public function title(): string
    {
        return match ($this) {
            self::UPDATE_RIGHT => 'Update Right',
            self::UPDATE_LEFT => 'Update Left',
            self::UPDATE_BOTH => 'Update Both',
            self::MIRROR_RIGHT => 'Mirror to Right',
            self::MIRROR_LEFT => 'Mirror to Left',
        };
    }

    public function explanation(): string
    {
        return match ($this) {
            self::UPDATE_RIGHT => 'What is newer or only there on the left is copied to the right.',
            self::UPDATE_LEFT => 'What is newer or only there on the right is copied to the left.',
            self::UPDATE_BOTH => 'What is newer or only there on one side is copied to the other.',
            self::MIRROR_RIGHT => 'The right side becomes what the left one is. What only the right side has is deleted.',
            self::MIRROR_LEFT => 'The left side becomes what the right one is. What only the left side has is deleted.',
        };
    }

    /**
     * The side that something with a status is copied to, or null when it is not copied.
     */
    public function copiesTo(Status $status): ?Side
    {
        if (! is_null($side = $this->mirrored())) {
            return match ($status) {
                Status::LEFT_NEWER, Status::RIGHT_NEWER, Status::DIFFERENT, Status::orphan($side->other()) => $side,
                default => null,
            };
        }

        return match ($status) {
            Status::LEFT_NEWER, Status::LEFT_ORPHAN => $this === self::UPDATE_LEFT ? null : Side::RIGHT,
            Status::RIGHT_NEWER, Status::RIGHT_ORPHAN => $this === self::UPDATE_RIGHT ? null : Side::LEFT,
            default => null,
        };
    }

    /**
     * The side that something with a status is deleted on, or null when it stays.
     */
    public function deletesOn(Status $status): ?Side
    {
        $side = $this->mirrored();

        return ! is_null($side) && $status === Status::orphan($side) ? $side : null;
    }

    /**
     * The side that a mirror changes.
     */
    public function mirrored(): ?Side
    {
        return match ($this) {
            self::MIRROR_RIGHT => Side::RIGHT,
            self::MIRROR_LEFT => Side::LEFT,
            default => null,
        };
    }
}
