<?php

namespace App\Text\Editing;

use App\Text\Comparison;
use App\Text\Row;
use App\Text\Side;

/**
 * One stretch of rows, with the lines on it, as it was and as an edit made it. Every edit is one of
 * these, so making it, undoing it and redoing it are the same operation on text and rows at once.
 *
 * The numbers in it are true at the moment it was made. It can therefore be reverted only while it
 * is the last change that stands, and applied again only in the state it was reverted to.
 */
readonly class Change implements Undoable
{
    /**
     * @param  int  $row  The first row of the stretch.
     * @param  list<Row>  $rowsBefore
     * @param  list<Row>  $rowsAfter
     */
    public function __construct(
        public int $row,
        public array $rowsBefore,
        public array $rowsAfter,
        public LineChange $left,
        public LineChange $right,
    ) {}

    public function side(Side $side): LineChange
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }

    /**
     * Whether it changes the text of a side, and not only its rows.
     */
    public function touches(Side $side): bool
    {
        return ! $this->side($side)->isNone();
    }

    public function apply(Comparison $comparison): void
    {
        $this->left->apply($comparison->left);
        $this->right->apply($comparison->right);

        $comparison->replace($this->row, count($this->rowsBefore), $this->rowsAfter);
        $comparison->shift($this->row + count($this->rowsAfter), $this->left->growth(), $this->right->growth());
    }

    public function revert(Comparison $comparison): void
    {
        $this->left->revert($comparison->left);
        $this->right->revert($comparison->right);

        $comparison->replace($this->row, count($this->rowsAfter), $this->rowsBefore);
        $comparison->shift($this->row + count($this->rowsBefore), -$this->left->growth(), -$this->right->growth());
    }

    /**
     * This change and the next as one, or null when the next is about other rows or lines. It keeps
     * a run of typing in one line as small as a single change.
     */
    public function with(self $next): ?self
    {
        if ($this->row !== $next->row || count($this->rowsAfter) !== count($next->rowsBefore)) {
            return null;
        }

        $left = $this->left->with($next->left);
        $right = $this->right->with($next->right);

        return is_null($left) || is_null($right)
            ? null
            : new self($this->row, $this->rowsBefore, $next->rowsAfter, $left, $right);
    }
}
