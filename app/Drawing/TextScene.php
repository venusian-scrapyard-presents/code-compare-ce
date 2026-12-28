<?php

namespace App\Drawing;

use App\Text\Comparison;
use App\Text\Difference;
use App\Text\Editing\EditableComparison;
use App\Text\Editing\EditState;
use App\Text\LineEnding;
use App\Text\LineResult;
use App\Text\Side;
use App\Text\Viewing\CopyButtons;
use App\Text\Viewing\CopyMark;
use App\Text\Viewing\Differences;
use App\Text\Viewing\Marks;
use App\Text\Viewing\Ruler;
use App\Text\Viewing\Selection;
use App\Text\Viewing\VisibleRows;
use Closure;
use Surface\Contracts\Drawing\Commands\Rect;

/**
 * Everything the text view shows at one moment, as plain values: only the rows on screen, however many
 * there are.
 */
readonly class TextScene
{
    /**
     * @param  array<string, TextRowLook>  $rows  What shows, from the top down, by a key of its own.
     * @param  float  $height  How high the whole list is, counted in rows.
     * @param  array{?string, ?string}  $messages  What each pane says in place of its rows.
     * @param  bool  $hasFocus  Whether the text has the keyboard.
     * @param  bool  $hasCounts  Whether a bar says how many rows it hides.
     * @param  bool  $hasWhitespace  Whether spaces and tabs are shown.
     * @param  Side|null  $dropSide  The pane a dragged file is over.
     * @param  bool  $isBehind  Whether some rows are still without what is marked in them.
     */
    public function __construct(
        public TextLayout $layout,
        public array $rows = [],
        public float $height = 0.0,
        public array $messages = [null, null],
        public bool $hasFocus = false,
        public bool $hasCounts = true,
        public bool $hasWhitespace = false,
        public ?Side $dropSide = null,
        public bool $isBehind = false,
    ) {}

    /**
     * @param  bool  $hasCaret  Whether the caret is shown: it blinks.
     * @param  (Closure(): bool)|null  $goesOn  Asked before the marks of another row are worked out, which
     *                                          can take long. While it says no such rows go without.
     * @param  EditableComparison|null  $editing  Says what editing did to each line. Null shows nothing of it.
     * @param  CopyButtons|null  $buttons  Null shows none.
     */
    public static function of(
        TextLayout $layout,
        Comparison $comparison,
        VisibleRows $rows,
        Differences $differences,
        Selection $selection,
        Ruler $ruler,
        bool $hasFocus = false,
        bool $hasCaret = false,
        bool $hasCounts = true,
        bool $hasWhitespace = false,
        ?Side $dropSide = null,
        ?Closure $goesOn = null,
        ?EditableComparison $editing = null,
        ?CopyButtons $buttons = null,
    ): self {
        $looks = [];
        $isBehind = false;
        $edited = array_combine(array_column(Side::cases(), 'name'), array_map(fn (Side $side) => $editing?->hasEdits($side) ?? false, Side::cases()));
        $change = fn (Side $side, ?int $line) => is_null($line) || ! $edited[$side->name] ? null : match ($editing->editState($side, $line)) {
            EditState::UNCHANGED => null,
            EditState::EDITED => 'line-edited',
            EditState::SAVED => 'line-saved',
        };

        foreach ($rows->between($layout->top, $layout->top + $layout->seen()) as $place) {
            if (! is_null($place->bar)) {
                $looks["bar {$place->row}"] = new TextRowLook($place->top, hidden: $place->bar->count, isOpen: $place->bar->isOpen);

                continue;
            }

            $number = $place->row;
            $marks = $differences->knownMarks($number);

            if (is_null($marks) && (is_null($goesOn) || $goesOn())) {
                $marks = $differences->marks($number);
            }

            $isBehind = $isBehind || is_null($marks);
            $bracket = self::bracket($differences, $rows, $comparison, $number);
            $cells = array_map(
                fn (Side $side) => self::cell(
                    $side, $number, $comparison, $differences, $selection, $ruler, $marks, $bracket, $layout->hasNumbers, $hasFocus && $hasCaret, $hasWhitespace,
                    $change($side, $comparison->row($number)->line($side)), $buttons?->at($side, $number), $buttons?->isOfSelection($side, $number) ?? false,
                ),
                Side::cases(),
            );
            $looks["row {$number}"] = new TextRowLook($place->top, $cells[0], $cells[1], isCurrent: $number === $selection->row);
        }

        return new self($layout, $looks, $rows->height(), hasFocus: $hasFocus, hasCounts: $hasCounts, hasWhitespace: $hasWhitespace, dropSide: $dropSide, isBehind: $isBehind);
    }

    /**
     * Where a row or a bar is on the canvas, from edge to edge.
     */
    public function rect(TextRowLook $look): Rect
    {
        $height = match (true) {
            is_null($look->hidden) => $this->layout->rowHeight,
            $this->hasCounts => $this->layout->barHeight,
            default => 1.0,
        };

        return new Rect(0.0, $this->layout->y($look->top), $this->layout->width, $height);
    }

    private static function cell(
        Side $side,
        int $number,
        Comparison $comparison,
        Differences $differences,
        Selection $selection,
        Ruler $ruler,
        ?Marks $marks,
        ?Bracket $bracket,
        bool $hasNumbers,
        bool $hasCaret,
        bool $hasWhitespace,
        ?string $change,
        ?CopyMark $button,
        bool $buttonIsOfSelection,
    ): TextCellLook {
        $row = $comparison->row($number);
        $line = $row->line($side);
        $look = self::line($side, $number, $comparison, $marks, $hasWhitespace);
        $text = $look->text ?? '';
        $part = $selection->partOf($side, $number);
        $selected = is_null($part) ? null : [
            $ruler->x($text, $part[0]),
            is_null($part[1]) ? null : $ruler->x($text, $part[1]),
        ];
        $caret = $hasCaret && $selection->side === $side && $selection->row === $number && ! $selection->isOfRows()
            ? $ruler->x($text, $selection->offset)
            : null;

        if (is_null($line)) {
            return new TextCellLook(null, bracket: $bracket, selected: $selected, caret: $caret, button: $button, buttonIsOfSelection: $buttonIsOfSelection);
        }

        $isOrphan = ! $row->has($side->other());

        return new TextCellLook(
            $text,
            match ($differences->result($number)) {
                LineResult::IMPORTANT => $isOrphan ? 'row-important-orphan' : 'row-important',
                LineResult::UNIMPORTANT => $isOrphan ? 'row-unimportant-orphan' : 'row-unimportant',
                default => 'window',
            },
            $look->marks,
            $hasNumbers ? $line + 1 : null,
            $bracket,
            $selected,
            $caret,
            $look->ending,
            $look->endingColor,
            $change,
            $button,
            $buttonIsOfSelection,
        );
    }

    /**
     * The line a side has on a row, with what is marked in it and nothing around it.
     *
     * @param  bool  $hasWhitespace  Whether the mark of the line's ending is shown.
     */
    public static function line(Side $side, int $number, Comparison $comparison, ?Marks $marks, bool $hasWhitespace): TextCellLook
    {
        $row = $comparison->row($number);

        if (is_null($line = $row->line($side))) {
            return new TextCellLook(null);
        }

        $ending = $comparison->document($side)->line($line)->ending;
        $color = fn (Difference $difference) => $difference === Difference::IMPORTANT ? 'text-important' : 'text-unimportant';

        return new TextCellLook(
            $comparison->document($side)->line($line)->text,
            marks: array_map(fn (array $mark) => [$mark[0], $mark[1], $color($mark[2])], $marks?->on($side) ?? []),
            ending: $hasWhitespace ? match ($ending) {
                LineEnding::UNIX => '¶',
                LineEnding::WINDOWS, LineEnding::DAMAGED_WINDOWS => '¤',
                LineEnding::MACINTOSH => '«',
                LineEnding::NONE => null,
            } : null,
            endingColor: $comparison->settings->compareLineEndings && $row->has($side->other()) && $ending !== $comparison->document($side->other())->line($row->line($side->other()))->ending
                ? 'text-important'
                : null,
        );
    }

    /**
     * The piece of a bracket beside a row. A section goes on over rows that are shown under each other and
     * follow each other in the comparison.
     */
    private static function bracket(Differences $differences, VisibleRows $rows, Comparison $comparison, int $row): ?Bracket
    {
        $isInside = fn (int $row) => $row >= 0 && $row < count($comparison) && $rows->has($row) && $differences->isDifference($row);

        return $isInside($row) ? Bracket::of(! $isInside($row - 1), ! $isInside($row + 1)) : null;
    }
}
