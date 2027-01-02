<?php

namespace App\Workspace;

use App\Text\RowState;
use App\Text\Side;
use App\Text\Viewing\Ruler;

/**
 * What is said about a text comparison below its texts: the number of difference sections, what the row of
 * the caret is, how typing goes in, how long the files took to load, and the place of the caret on each side.
 */
readonly class TextStatus
{
    /**
     * @param  array{string, string}  $places  Under the left side and under the right one.
     */
    public function __construct(
        public string $result = '',
        public string $row = '',
        public string $mode = '',
        public string $time = '',
        private array $places = ['', ''],
    ) {}

    public static function of(TextComparison $text): self
    {
        if (is_null($text->editing)) {
            return new self;
        }

        return new self(
            number_format(array_sum($text->sections)).' difference section(s)',
            self::row($text),
            $text->editing->isReadOnly($text->selection->side) ? 'Read-only' : 'Insert',
            is_null($text->seconds) ? '' : 'Load time: '.number_format($text->seconds, $text->seconds < 10 ? 2 : 0).' seconds',
            array_map(fn (Side $side) => self::place($text, $side), Side::cases()),
        );
    }

    /**
     * The line and the column of the caret on a side, and what the character there is in the file's format.
     * On the other side than the caret's, the column is that of the caret. A gap has no line.
     */
    public function placeOn(Side $side): string
    {
        return $this->places[$side === Side::LEFT ? 0 : 1];
    }

    /**
     * The column of the caret, from 1. Columns are counted as they are seen: a tab goes to the next stop.
     */
    public static function column(TextComparison $text): int
    {
        return (int) new Ruler(tabStop: $text->ruler->tabStop)->x($text->text($text->selection->side, $text->selection->row), $text->selection->offset) + 1;
    }

    private static function row(TextComparison $text): string
    {
        $row = $text->selection->row;

        return match ($text->differences->isDifference($row) ? $text->editing->comparison->row($row)->state() : RowState::UNCHANGED) {
            RowState::UNCHANGED, null => 'Same',
            RowState::CHANGED_IMPORTANT => 'Important Difference',
            RowState::CHANGED_UNIMPORTANT => 'Unimportant Difference',
            RowState::LEFT_ORPHAN_IMPORTANT => 'Left Orphan, Important',
            RowState::RIGHT_ORPHAN_IMPORTANT => 'Right Orphan, Important',
            RowState::LEFT_ORPHAN_UNIMPORTANT => 'Left Orphan, Unimportant',
            RowState::RIGHT_ORPHAN_UNIMPORTANT => 'Right Orphan, Unimportant',
        };
    }

    private static function place(TextComparison $text, Side $side): string
    {
        $selection = $text->selection;
        $line = $text->editing->comparison->row($selection->row)->line($side);

        if (is_null($line)) {
            return '';
        }

        return ($line + 1).': '.self::column($text).'  Default text';
    }
}
