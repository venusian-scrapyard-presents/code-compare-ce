<?php

namespace App\Drawing;

use App\Folders\ContentResult;
use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\Status;

/**
 * How a row looks. Two looks that are equal draw the same, so a row is drawn again only when its look
 * has changed.
 */
readonly class RowLook
{
    public function __construct(
        public int $level,
        public CellLook $left,
        public CellLook $right,
        public string $gutter,
        public ?GutterMark $result = null,
        public ?string $note = null,
    ) {}

    /**
     * A row that is selected on either side is highlighted across both.
     *
     * @param  int  $position  The row's place in the list: every other one is striped.
     * @param  bool  $hasFocus  Whether the view has the keyboard.
     * @param  bool  $isBusy  Whether its contents are being compared now.
     * @param  string|null  $note  What there is to say of its result.
     */
    public static function of(Row $row, int $position, Selection $selection, bool $hasFocus, Format $format, bool $isBusy = false, ?string $note = null): self
    {
        $selected = $selection->has($row) ? ($hasFocus ? 'selection' : 'selection-unfocused') : null;
        $plain = $position % 2 === 1 ? 'stripe' : 'window';

        return new self(
            $row->level,
            self::cell($row, Side::LEFT, $selected, $plain, $format),
            self::cell($row, Side::RIGHT, $selected, $plain, $format),
            $selected ?? 'gutter',
            $isBusy ? GutterMark::BUSY : GutterMark::of($row->isFolder() ? ContentResult::NOT_COMPARED : $row->contentResult),
            $isBusy ? null : $note,
        );
    }

    public function cellOn(Side $side): CellLook
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }

    /**
     * The first that applies decides a colour: the selection, a folder's size and time, a filtered side,
     * the status, the stripe.
     *
     * @param  string|null  $selected  The background of the selection, if the row is in it.
     */
    private static function cell(Row $row, Side $side, ?string $selected, string $plain, Format $format): CellLook
    {
        if (is_null($entry = $row->entry($side))) {
            return new CellLook($selected ?? $plain);
        }

        $isFiltered = $row->isFiltered($side);
        $status = match (true) {
            $isFiltered => 'filtered',
            $row->isFolder() => is_null($row->pair->onlySide()) ? 'text' : 'orphan',
            default => self::colorOf($row->status, $side),
        };

        return new CellLook(
            $selected ?? ($isFiltered ? 'filtered-background' : $plain),
            $entry->name,
            is_null($selected) ? $status : 'text',
            // A folder's mark has the colours of what is beneath it, which can be several.
            $row->isFolder() ? null : $status,
            self::expander($row),
            Mark::of($row, $side),
            $format->size($row->size($side)),
            $format->time($entry->modified),
            match (true) {
                ! is_null($selected) => 'text',
                $row->isFolder() => 'folder-extra',
                default => $status,
            },
            $row->error($side)?->value,
        );
    }

    private static function colorOf(Status $status, Side $side): string
    {
        return match ($status) {
            Status::SAME => 'same',
            Status::LEFT_NEWER => $side === Side::LEFT ? 'newer' : 'older',
            Status::RIGHT_NEWER => $side === Side::RIGHT ? 'newer' : 'older',
            Status::DIFFERENT => 'different',
            Status::LEFT_ORPHAN, Status::RIGHT_ORPHAN => 'orphan',
            Status::UNKNOWN => 'unknown',
            Status::NONE => 'filtered',
        };
    }

    private static function expander(Row $row): ?Expander
    {
        return match (true) {
            ! $row->isFolder() => null,
            $row->isBeingRead() || $row->opensWhenRead => Expander::BUSY,
            $row->isOpen => Expander::OPEN,
            // A folder that was read and is empty, or could not be, has nothing to open.
            $row->isRead && ! $row->children => null,
            default => Expander::CLOSED,
        };
    }
}
