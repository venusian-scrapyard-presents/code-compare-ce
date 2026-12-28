<?php

namespace App\Text\Viewing;

use App\Text\Comparison;
use App\Text\Side;

/**
 * The buttons in the gutters that copy to the other side. There is one on the first row of each section,
 * for the section. Where several rows are selected, or whole ones, there is one on the first of them on
 * that side, for the selection, and none for the sections it reaches into. It is there whether or not a
 * selected row differs, so that one line can be copied by itself wherever it is.
 *
 * It goes by the rows and the selection as they are when it is made.
 */
class CopyButtons
{
    /** @var list<int> The selected rows, when a button is to act on them. */
    private readonly array $selected;

    /**
     * @param  bool  $leftIsEditable  Whether lines can be copied to the left side.
     * @param  bool  $rightIsEditable  Whether lines can be copied to the right side.
     */
    public function __construct(
        private readonly Comparison $comparison,
        private readonly Differences $differences,
        private readonly VisibleRows $rows,
        private readonly Selection $selection,
        private readonly bool $leftIsEditable = true,
        private readonly bool $rightIsEditable = true,
    ) {
        $selected = $selection->isEmpty() ? [] : $selection->rows($rows);
        $isOfRows = $selection->isOfRows() || count($selected) > 1;
        $this->selected = $isOfRows ? $selected : [];
    }

    /**
     * The button on a row of a side, or null when there is none.
     */
    public function at(Side $side, int $row): ?CopyMark
    {
        $rows = $this->rows($side, $row);

        return $rows === [] ? null : $this->mark($side, $rows);
    }

    /**
     * Whether the button on a row of a side is the one of the selection, which looks unlike a section's.
     */
    public function isOfSelection(Side $side, int $row): bool
    {
        return $side === $this->selection->side && $this->selected !== [] && $row === $this->selected[0] && $this->rows($side, $row) !== [];
    }

    /**
     * The rows the button there copies, or none when there is no button.
     *
     * @return list<int>
     */
    public function rows(Side $side, int $row): array
    {
        if (! ($side === Side::LEFT ? $this->rightIsEditable : $this->leftIsEditable)) {
            return [];
        }

        $selected = $side === $this->selection->side ? $this->selected : [];

        if ($selected !== [] && $row === $selected[0]) {
            return $selected;
        }

        if (! $this->isShownDifference($row) || $this->isShownDifference($row - 1)) {
            return [];
        }

        $section = $this->differences->sectionAt($row);
        $last = $section->from + $section->count - 1;

        return $this->reaches($selected, $section->from, $last) ? [] : $this->rows->rows($row, $last);
    }

    private function isShownDifference(int $row): bool
    {
        return $row >= 0 && $this->rows->has($row) && $this->differences->isDifference($row);
    }

    /**
     * @param  list<int>  $selected
     */
    private function reaches(array $selected, int $from, int $to): bool
    {
        if ($selected === [] || $selected[0] > $to || array_last($selected) < $from) {
            return false;
        }

        // Most selections have no holes, and then this is the answer.
        return count($selected) === array_last($selected) - $selected[0] + 1
            || array_any($selected, fn (int $row) => $row >= $from && $row <= $to);
    }

    /**
     * @param  non-empty-list<int>  $rows
     */
    private function mark(Side $side, array $rows): CopyMark
    {
        [$puts, $removes] = [false, false];

        foreach ($rows as $number) {
            $row = $this->comparison->row($number);
            $row->has($side) ? $puts = true : $removes = true;

            if ($puts && $removes) {
                return CopyMark::COPY_AND_REMOVE;
            }
        }

        return $removes ? CopyMark::REMOVE : CopyMark::COPY;
    }
}
