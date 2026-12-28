<?php

namespace Tests\Fixtures;

use App\Folders\Transfers\Plan;
use App\Workspace\TransferCounter;
use App\Workspace\TransferQuestion;
use Closure;
use RuntimeException;

/**
 * A user who agrees to copy or move when the test says so.
 */
class AnsweredTransferQuestion implements TransferQuestion
{
    /** @var list<TransferCounter> The counter of every question. */
    public array $asked = [];

    private ?Closure $open = null;

    public function ask(TransferCounter $counter, Closure $answered): void
    {
        $this->asked[] = $counter;
        $this->open = $answered;
    }

    public function isAsking(): bool
    {
        return ! is_null($this->open);
    }

    /**
     * Agree to the plan as it is now, which has to be finished as it has to be in the dialog.
     */
    public function agree(): Plan
    {
        $plan = array_last($this->asked)->plan() ?? throw new RuntimeException('The plan is not finished.');
        $this->close($plan);

        return $plan;
    }

    public function cancel(): void
    {
        $this->close(null);
    }

    private function close(?Plan $plan): void
    {
        [$open, $this->open] = [$this->open, null];
        $open($plan);
    }
}
