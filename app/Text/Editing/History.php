<?php

namespace App\Text\Editing;

/**
 * The steps of a comparison that can be undone and redone, one list for both sides. It keeps their
 * order and says which belong together; reverting and applying them is for the comparison.
 */
class History
{
    /** @var list<Step> */
    private array $done = [];

    /** @var list<Step> The steps that were undone, the next to redo last. */
    private array $undone = [];

    /**
     * Take in a step that was made. What could be redone is gone.
     *
     * @param  Position|null  $from  Where the step started, when it may go on with the one before.
     * @return Step The step it is now part of.
     */
    public function record(Step $step, ?Position $from = null): Step
    {
        $this->undone = [];
        $last = $this->last();

        if (! is_null($last) && ! is_null($from) && $last->goesOnWith($step, $from)) {
            $last->absorb($step);

            return $last;
        }

        return $this->done[] = $step;
    }

    /**
     * Let nothing go on with the last step.
     */
    public function endRun(): void
    {
        $this->last()?->goOnAt(null);
    }

    /**
     * The step the next undo takes back.
     */
    public function last(): ?Step
    {
        return $this->done === [] ? null : $this->done[array_key_last($this->done)];
    }

    /**
     * The step the next redo makes again.
     */
    public function next(): ?Step
    {
        return $this->undone === [] ? null : $this->undone[array_key_last($this->undone)];
    }

    public function undo(): ?Step
    {
        $step = array_pop($this->done);

        if (! is_null($step)) {
            $this->undone[] = $step;
            $this->endRun();
        }

        return $step;
    }

    public function redo(): ?Step
    {
        $step = array_pop($this->undone);

        if (! is_null($step)) {
            $this->done[] = $step;
            $this->endRun();
        }

        return $step;
    }

    public function clear(): void
    {
        $this->done = $this->undone = [];
    }
}
