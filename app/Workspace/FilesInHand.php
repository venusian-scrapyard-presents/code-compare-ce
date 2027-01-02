<?php

namespace App\Workspace;

use Closure;

/**
 * Lets the app end only when no worker has a file in hand. The workers end with the app, whatever they are
 * doing, so a file that is being copied would be dropped. Runs of closed tabs count too.
 */
class FilesInHand
{
    /** @var list<TabRuns> */
    private array $kinds;

    /** @var list<Closure(): void> What is done once nothing is under way. */
    private array $waiting = [];

    private bool $isListening = false;

    /**
     * @param  TabRuns  ...$kinds  The runs that change files. Comparing contents only reads, and may be dropped.
     */
    public function __construct(TabRuns ...$kinds)
    {
        $this->kinds = array_values($kinds);
    }

    public function areThere(): bool
    {
        return array_any($this->kinds, fn (TabRuns $runs) => $runs->areUnderWay());
    }

    /**
     * Begin nothing more, and go on when the workers are done with what they have: at once when they have nothing.
     *
     * @param  Closure(): void  $then
     */
    public function finish(Closure $then): void
    {
        $this->waiting[] = $then;
        $this->goOn();
    }

    private function goOn(): void
    {
        if ($this->waiting === []) {
            return;
        }

        if (! $this->areThere()) {
            [$waiting, $this->waiting] = [$this->waiting, []];
            array_map(fn (Closure $then) => $then(), $waiting);

            return;
        }

        if (! $this->isListening) {
            $this->isListening = true;
            array_map(fn (TabRuns $runs) => $runs->onEnd($this->goOn(...)), $this->kinds);
        }

        // Another run may have been begun while the last ones came to their end.
        array_map(fn (TabRuns $runs) => $runs->stopAll(), $this->kinds);
    }
}
