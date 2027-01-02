<?php

namespace App\Text\Editing;

use App\Text\Side;

/**
 * What one undo takes back: the changes a command made, in order, or those of a run of typing or
 * deleting. It also keeps what the caller attached, to hand it back on undo and on redo.
 */
class Step
{
    /** @var list<Undoable> */
    public private(set) array $changes = [];

    public private(set) mixed $before = null;

    public private(set) mixed $after = null;

    private bool $isAttached = false;

    /** Where a command must be given to go on with this step, or null when none can. */
    private ?Position $goesOnAt = null;

    /** @var array{int, int} */
    public private(set) array $revisionsAfter;

    /**
     * @param  array{int, int}  $revisionsBefore  The revision of the left and the right text before it.
     */
    public function __construct(
        public readonly StepName $name,
        public readonly Side $side,
        public readonly array $revisionsBefore,
    ) {
        $this->revisionsAfter = $revisionsBefore;
    }

    /**
     * @param  array{int, int}  $revisions  The revision of the left and the right text after the change.
     */
    public function add(Undoable $change, array $revisions): void
    {
        $last = array_key_last($this->changes);
        $joined = ! is_null($last) && $this->changes[$last] instanceof Change && $change instanceof Change
            ? $this->changes[$last]->with($change)
            : null;

        if (is_null($joined)) {
            $this->changes[] = $change;
        } else {
            $this->changes[$last] = $joined;
        }

        $this->revisionsAfter = $revisions;
    }

    public function goOnAt(?Position $position): void
    {
        $this->goesOnAt = $position;
    }

    /**
     * Whether a step of the same kind that starts at a place goes on with this one.
     */
    public function goesOnWith(self $next, Position $from): bool
    {
        return $this->name === $next->name
            && $this->side === $next->side
            && ($this->goesOnAt?->equals($from) ?? false);
    }

    /**
     * Take the next step in, so that both are undone at once.
     */
    public function absorb(self $next): void
    {
        foreach ($next->changes as $change) {
            $this->add($change, $next->revisionsAfter);
        }

        $this->goesOnAt = $next->goesOnAt;
    }

    /**
     * Keep a value for undo and one for redo. The first value before the step stays when more is
     * attached to it later, and the last value after it counts.
     */
    public function attach(mixed $before, mixed $after): void
    {
        if (! $this->isAttached) {
            $this->before = $before;
            $this->isAttached = true;
        }

        $this->after = $after;
    }
}
