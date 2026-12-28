<?php

namespace App\Drawing;

use App\Folders\Row;
use App\Folders\Selection;
use App\Folders\Side;
use App\Folders\SortColumn;
use App\Folders\SortOrder;
use App\Folders\Tree;
use Closure;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;

/**
 * Everything the folder view shows at one moment, as plain values: only the rows on screen, however many
 * there are.
 */
readonly class FolderScene
{
    /**
     * @param  array<int, RowLook>  $rows  The rows that show, by their place in the list.
     * @param  array{?string, ?string}  $messages  What each pane says in place of its rows.
     * @param  Side|null  $dropSide  The pane a dragged folder is over.
     */
    public function __construct(
        public FolderLayout $layout,
        public SortOrder $order,
        public array $rows = [],
        public array $messages = [null, null],
        public ?Side $dropSide = null,
    ) {}

    /**
     * @param  array{?string, ?string}  $messages
     * @param  (Closure(Row): bool)|null  $isBusy  Whether the contents of a row are being compared now.
     * @param  (Closure(Row): ?string)|null  $noteOn  What there is to say of a row's result.
     */
    public static function of(
        FolderLayout $layout,
        Tree $tree,
        Selection $selection,
        bool $hasFocus,
        Format $format,
        array $messages = [null, null],
        ?Side $dropSide = null,
        ?Closure $isBusy = null,
        ?Closure $noteOn = null,
    ): self {
        [$first, $last] = $layout->shown();
        $rows = [];

        foreach ($tree->visible($first, $last - $first + 1) as $index => $row) {
            $rows[$first + $index] = RowLook::of(
                $row,
                $first + $index,
                $selection,
                $hasFocus,
                $format,
                ! is_null($isBusy) && $isBusy($row),
                is_null($noteOn) ? null : $noteOn($row),
            );
        }

        return new self($layout, $tree->order, $rows, $messages, $dropSide);
    }

    /**
     * The whole text of every cell that is cut off, why a folder could not be read, and in the gutter what
     * there is to say of a result, each where it shows.
     *
     * @return list<CanvasTooltip>
     */
    public function tooltips(Lettering $lettering): array
    {
        $tooltips = [];

        foreach ($this->rows as $position => $row) {
            $gutter = is_null($row->note) ? null : $this->visiblePart($position, $this->layout->paneWidth, $this->layout->gutterWidth);

            if (! is_null($gutter)) {
                $tooltips[] = new CanvasTooltip($gutter, $row->note);
            }

            foreach (Side::cases() as $side) {
                $cell = $row->cellOn($side);

                if (is_null($cell->name)) {
                    continue;
                }

                foreach ($this->layout->cells($side) as [$column, $left, $width]) {
                    $isName = $column === SortColumn::NAME;
                    $text = $this->text($cell, $column);
                    $isCut = ! $lettering->fits($text, $this->room($side, $row->level, $column, $width));
                    $lines = array_filter([$isCut || ($isName && $cell->error) ? $text : null, $isName ? $cell->error : null]);
                    $rect = $this->visiblePart($position, $left, $width);

                    if ($lines && ! is_null($rect)) {
                        $tooltips[] = new CanvasTooltip($rect, implode("\n", $lines));
                    }
                }
            }
        }

        return $tooltips;
    }

    public function text(CellLook $cell, SortColumn $column): string
    {
        return match ($column) {
            SortColumn::NAME => $cell->name ?? '',
            SortColumn::SIZE => $cell->size,
            SortColumn::MODIFIED => $cell->modified,
        };
    }

    /**
     * How wide a text in a column can be.
     */
    public function room(Side $side, int $level, SortColumn $column, float $width): float
    {
        $before = $column === SortColumn::NAME
            ? $this->layout->nameParts($side, $level)['text'] - $this->layout->paneLeft($side)
            : $this->layout->padding;

        return max(0.0, $width - $before - $this->layout->padding);
    }

    /**
     * What shows of a cell under the headers and above the lower edge, or null when nothing does.
     */
    private function visiblePart(int $position, float $left, float $width): ?Rect
    {
        $row = $this->layout->row($position);
        $top = max($row->y, $this->layout->headerHeight);
        $height = min($row->y + $row->height, $this->layout->height) - $top;

        return $height > 0.0 && $width > 0.0 ? new Rect($left, $top, $width, $height) : null;
    }
}
