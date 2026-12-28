<?php

namespace Tests\Fixtures;

use App\Folders\Deletion\Plan;
use App\Workspace\DeleteQuestion;
use App\Workspace\DeletionCounter;
use Closure;
use RuntimeException;

/**
 * A user who agrees to delete when the test says so.
 */
class AnsweredDeleteQuestion implements DeleteQuestion
{
    /** @var list<DeletionCounter> The counter of every question. */
    public array $asked = [];

    /** @var list<bool|null> Whether the trash was offered as chosen with each question, or not offered. */
    public array $offered = [];

    private ?Closure $open = null;

    public function ask(DeletionCounter $counter, ?bool $toTrash, Closure $answered): void
    {
        $this->asked[] = $counter;
        $this->offered[] = $toTrash;
        $this->open = $answered;
    }

    public function isAsking(): bool
    {
        return ! is_null($this->open);
    }

    /**
     * Agree to the plan as it is now, which has to be finished as it has to be in the dialog.
     *
     * @param  bool|null  $toTrash  Null leaves the trash as it was offered.
     */
    public function agree(?bool $toTrash = null): Plan
    {
        $plan = array_last($this->asked)->plan() ?? throw new RuntimeException('The plan is not finished.');
        $this->close($plan, $toTrash ?? array_last($this->offered) ?? false);

        return $plan;
    }

    public function cancel(): void
    {
        $this->close(null, false);
    }

    private function close(?Plan $plan, bool $toTrash): void
    {
        [$open, $this->open] = [$this->open, null];
        $open($plan, $toTrash);
    }
}
