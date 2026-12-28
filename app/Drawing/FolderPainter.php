<?php

namespace App\Drawing;

use App\Folders\Side;
use App\Folders\SortColumn;
use Surface\Contracts\Fonts\SetLine;
use Surface\Drawing\CommandBuffer;

/**
 * Draws scenes of the folder view: the whole of one, or only the rows that differ from the one before.
 */
class FolderPainter
{
    private readonly Shapes $shapes;

    /** The scene last drawn. */
    private ?FolderScene $before = null;

    public function __construct(
        private readonly Palette $palette,
        public readonly Lettering $lettering,
    ) {
        $this->shapes = new Shapes($palette);
    }

    /**
     * What it takes to show a scene, or null when it shows already.
     *
     * @param  bool  $whole  Whether the last scene does not show any more.
     */
    public function draw(FolderScene $scene, bool $whole = false): ?Drawing
    {
        if (! $whole && $scene == $this->before) {
            return null;
        }

        $this->before = $scene;
        $buffer = new CommandBuffer;
        $this->drawAll($buffer, $scene);

        return new Drawing($buffer->finish());
    }

    private function drawAll(CommandBuffer $buffer, FolderScene $scene): void
    {
        $layout = $scene->layout;
        $buffer->paint($this->palette->color('window'));
        $buffer->fillRect($layout->paneWidth, 0.0, $layout->gutterWidth, $layout->height, $this->palette->color('gutter'));

        foreach (array_keys($scene->rows) as $position) {
            $this->drawRow($buffer, $scene, $position);
        }

        foreach (Side::cases() as $side) {
            $this->drawMessage($buffer, $scene, $side);
        }

        foreach ([$layout->paneWidth, $layout->paneWidth + $layout->gutterWidth - 1.0] as $edge) {
            $buffer->fillRect($edge, 0.0, 1.0, $layout->height, $this->palette->color('gutter-line'));
        }

        if (! is_null($scene->dropSide)) {
            $pane = $layout->pane($scene->dropSide);
            $buffer->fillRect($pane->x, $pane->y, $pane->width, $pane->height, $this->palette->color('drop'));
        }

        $this->drawHeaders($buffer, $scene);
    }

    private function drawRow(CommandBuffer $buffer, FolderScene $scene, int $position): void
    {
        $layout = $scene->layout;
        $rect = $layout->row($position);
        $look = $scene->rows[$position];

        foreach (Side::cases() as $side) {
            $left = $layout->paneLeft($side);
            $background = $look->cellOn($side)->background ?? 'window';

            // The panes are equally wide, so a canvas of an odd width has a point left over at its edge.
            $width = $side === Side::LEFT ? $layout->paneWidth : $layout->width - $left;
            $buffer->fillRect($left, $rect->y, $width, $rect->height, $this->palette->color($background));

            if (! is_null($look->cellOn($side)->name)) {
                $this->drawCell($buffer, $scene, $look, $side, $rect->y);
            }
        }

        $buffer->fillRect($layout->paneWidth, $rect->y, $layout->gutterWidth, $rect->height, $this->palette->color($look->gutter ?? 'gutter'));

        if (! is_null($look->result)) {
            $this->shapes->result($buffer, $look->result, $layout->paneWidth + ($layout->gutterWidth - 16.0) / 2, $rect->y + 2.0);
        }

        foreach ([$layout->paneWidth, $layout->paneWidth + $layout->gutterWidth - 1.0] as $edge) {
            $buffer->fillRect($edge, $rect->y, 1.0, $rect->height, $this->palette->color('gutter-line'));
        }
    }

    private function drawCell(CommandBuffer $buffer, FolderScene $scene, RowLook $look, Side $side, float $top): void
    {
        $layout = $scene->layout;
        $cell = $look->cellOn($side);
        $parts = $layout->nameParts($side, $look->level);
        $mark = $top + ($layout->rowHeight - 16.0) / 2;

        foreach ($layout->cells($side) as [$column, $left, $width]) {
            $isName = $column === SortColumn::NAME;

            if ($isName) {
                // Only a deep row in a narrow pane reaches out of its column.
                $isTight = $parts['text'] > $left + $width;

                if ($isTight) {
                    $buffer->save();
                    $buffer->clipRect($left, $top, $width, $layout->rowHeight);
                }

                if (! is_null($cell->expander)) {
                    $this->shapes->expander($buffer, $cell->expander, $parts['expander'], $mark);
                }

                if (! is_null($cell->spot)) {
                    $this->shapes->spot($buffer, $cell->spot, $parts['mark'], $mark);
                }

                $this->shapes->mark($buffer, $cell->mark, $parts['mark'], $mark);

                if ($isTight) {
                    $buffer->restore();
                }
            }

            $line = $this->lettering->line($this->lettering->cut(
                $scene->text($cell, $column),
                $scene->room($side, $look->level, $column, $width),
            ));

            if (! is_null($line)) {
                // Sizes stand under each other from the right, so that their digits line up.
                $x = match ($column) {
                    SortColumn::NAME => $parts['text'],
                    SortColumn::SIZE => $left + $width - $layout->padding - $line->advance(),
                    SortColumn::MODIFIED => $left + $layout->padding,
                };

                $this->write($buffer, $line, $x, $top, $layout->rowHeight, $isName ? $cell->nameColor : $cell->extraColor);
            }
        }
    }

    private function drawMessage(CommandBuffer $buffer, FolderScene $scene, Side $side): void
    {
        $message = $scene->messages[$side->value];
        $pane = $scene->layout->pane($side);
        $line = is_null($message) ? null : $this->lettering->line($this->lettering->cut($message, $pane->width - 2 * $scene->layout->padding));

        if (! is_null($line)) {
            $this->write($buffer, $line, $pane->x + ($pane->width - $line->advance()) / 2, $pane->y + $pane->height / 3, $scene->layout->rowHeight, 'message');
        }
    }

    private function drawHeaders(CommandBuffer $buffer, FolderScene $scene): void
    {
        $layout = $scene->layout;
        $height = $layout->headerHeight;
        $buffer->fillRect(0.0, 0.0, $layout->width, $height, $this->palette->color('header'));

        foreach (Side::cases() as $side) {
            foreach ($layout->cells($side) as [$column, $left, $width]) {
                $isSorted = $scene->order->column === $column && $scene->order->side === $side;
                $room = $width - 2 * $layout->padding - ($isSorted ? 12.0 : 0.0);
                $title = match ($column) {
                    SortColumn::NAME => 'Name',
                    SortColumn::SIZE => 'Size',
                    SortColumn::MODIFIED => 'Modified',
                };

                if (! is_null($line = $this->lettering->line($this->lettering->cut($title, max(0.0, $room))))) {
                    $this->write($buffer, $line, $left + $layout->padding, 0.0, $height, 'header-text');
                }

                if ($isSorted && $width > 24.0) {
                    $this->shapes->sorted($buffer, $scene->order->descending, $left + $width - $layout->padding - 8.0, $height / 2 - 2.5);
                }

                if ($column !== SortColumn::NAME) {
                    $buffer->fillRect($left, 3.0, 1.0, $height - 6.0, $this->palette->color('header-line'));
                }
            }
        }

        foreach ([$layout->paneWidth, $layout->paneWidth + $layout->gutterWidth - 1.0] as $edge) {
            $buffer->fillRect($edge, 0.0, 1.0, $height, $this->palette->color('header-line'));
        }

        $buffer->fillRect(0.0, $height - 1.0, $layout->width, 1.0, $this->palette->color('header-line'));
    }

    /**
     * A line of text in the middle of a height.
     */
    private function write(CommandBuffer $buffer, SetLine $line, float $x, float $top, float $height, string $color): void
    {
        $baseline = round($top + ($height + $line->ascent() - $line->descent()) / 2);
        $buffer->glyphs($line, $x, $baseline, $this->palette->color($color));
    }
}
