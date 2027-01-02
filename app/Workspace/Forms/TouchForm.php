<?php

namespace App\Workspace\Forms;

use App\Folders\Alterations\Item;
use App\Folders\Alterations\Stamping;
use App\Folders\EntryKind;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Tree;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The time that the selected items are to have: one that is given, or that of what stands opposite.
 */
class TouchForm implements Form
{
    /** Whether each item takes the time of the other side. */
    public bool $takesOther = false;

    /** The time as it is typed, in the time zone the rows are shown in. */
    public string $time;

    /**
     * @param  non-empty-list<array{Row, Side}>  $picked
     */
    public function __construct(
        private readonly Tree $tree,
        private readonly array $picked,
        private readonly DateTimeZone $zone,
        DateTimeImmutable $now = new DateTimeImmutable,
    ) {
        $this->time = $now->setTimezone($zone)->format('Y-m-d H:i:s');
    }

    /**
     * Whether any of the items has something opposite whose time it could take.
     */
    public function hasOther(): bool
    {
        return array_any($this->picked, fn (array $one) => ! is_null($one[0]->entry($one[1]->other())?->modified));
    }

    public function problem(): ?string
    {
        return ! $this->takesOther && is_null($this->typed()) ? 'Write the time as 2027-01-31 13:45:00.' : null;
    }

    public function canStart(): bool
    {
        return is_null($this->problem()) && $this->items() !== [];
    }

    /**
     * @return list<Item>
     */
    public function items(): array
    {
        $items = [];

        foreach ($this->picked as [$row, $side]) {
            $other = $row->entry($side->other())?->modified;
            $time = $this->takesOther ? (is_null($other) ? null : (int) floor($other)) : $this->typed();

            if (! is_null($time)) {
                $kind = is_null($row->entry($side)->target) ? $row->entry($side)->kind : EntryKind::LINK;
                $items[] = new Item($row, $side, new Stamping($this->tree->base($side), $row->relativePath($side), $kind, $time));
            }
        }

        return $items;
    }

    private function typed(): ?int
    {
        foreach (['!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d'] as $format) {
            $time = DateTimeImmutable::createFromFormat($format, trim($this->time), $this->zone);

            // A day that the month does not have is taken for one in the next, and is none here.
            if ($time !== false && DateTimeImmutable::getLastErrors() === false) {
                return $time->getTimestamp();
            }
        }

        return null;
    }
}
