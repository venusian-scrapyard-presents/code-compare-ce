<?php

namespace Tests\Fixtures;

use App\Folders\Contents\Method;
use App\Workspace\ContentAnswer;
use App\Workspace\ContentQuestion;
use App\Workspace\SelectionCounter;
use Closure;

/**
 * A user who answers how to compare contents when the test says so.
 */
class AnsweredContentQuestion implements ContentQuestion
{
    /** @var list<Method> The method each question offered. */
    public array $offered = [];

    /** The counter of the last question. */
    public ?SelectionCounter $counter = null;

    private ?Closure $open = null;

    public function ask(SelectionCounter $counter, Method $method, Closure $answered): void
    {
        $this->offered[] = $method;
        [$this->counter, $this->open] = [$counter, $answered];
    }

    public function isAsking(): bool
    {
        return ! is_null($this->open);
    }

    public function answer(?ContentAnswer $answer): void
    {
        [$open, $this->open] = [$this->open, null];
        $open($answer);
    }
}
