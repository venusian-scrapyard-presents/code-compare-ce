<?php

namespace App\Drawing;

use App\Folders\EntryKind;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Status;

/**
 * The mark before a name: a file or a folder, and for a folder what is known of everything beneath it.
 */
readonly class Mark
{
    /**
     * @param  list<string>  $colors  The names of the colours in it, side by side. Empty for a plain one.
     * @param  bool  $isHollow  Whether some of what is beneath a folder is still unknown.
     */
    public function __construct(
        public bool $isFolder,
        public bool $isOpen = false,
        public array $colors = [],
        public bool $isHollow = false,
        public bool $isLink = false,
        public bool $hasError = false,
    ) {}

    /**
     * The mark of a row on a side where it exists.
     */
    public static function of(Row $row, Side $side): self
    {
        $hasError = ! is_null($row->error($side));

        if (! $row->isFolder()) {
            return new self(false, isLink: $row->pair->kind() === EntryKind::LINK, hasError: $hasError);
        }

        $isNotScanned = ! $row->isRead && ! $row->isBeingRead() && ! $row->isScanned && ! $row->opensWhenRead;
        $statuses = $row->statuses();
        $isUnknown = in_array(Status::UNKNOWN, $statuses, true);

        return new self(
            true,
            $row->isOpen,
            $isNotScanned && $isUnknown ? ['folder-not-scanned'] : self::colorsOf($statuses, $side),
            $isUnknown && ! $isNotScanned && ! $row->hasError(),
            ! is_null($row->entry($side)->target),
            $hasError,
        );
    }

    /**
     * The colours of the statuses beneath a folder as one side has them. Files that are the same, and
     * those only the other side has, add none.
     *
     * @param  list<Status>  $statuses
     * @return list<string>
     */
    private static function colorsOf(array $statuses, Side $side): array
    {
        $colors = array_map(fn (Status $status) => match ($status) {
            Status::LEFT_NEWER => $side === Side::LEFT ? 'newer' : 'older',
            Status::RIGHT_NEWER => $side === Side::RIGHT ? 'newer' : 'older',
            Status::DIFFERENT => 'different',
            Status::LEFT_ORPHAN => $side === Side::LEFT ? 'orphan' : null,
            Status::RIGHT_ORPHAN => $side === Side::RIGHT ? 'orphan' : null,
            Status::UNKNOWN, Status::SAME, Status::NONE => null,
        }, $statuses);

        return array_values(array_unique(array_filter($colors)));
    }
}
