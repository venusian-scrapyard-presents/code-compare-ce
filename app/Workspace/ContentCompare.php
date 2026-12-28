<?php

namespace App\Workspace;

use App\Folders\Contents\Method;
use App\Folders\Contents\Run;
use App\Sessions\AppSettings;
use App\Sessions\ContentCompareChoice;
use App\Text\Settings;
use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Compare Contents: asks how, runs it on the workers, and keeps the folder comparison true while it runs.
 */
class ContentCompare extends TabRuns
{
    /**
     * @param  Closure(string, string, Method, Settings, bool): ShouldPool  $gig  Makes the gig that compares two files.
     * @param  float  $batchEvery  The shortest time between two batches of results, in seconds.
     */
    public function __construct(
        Workspace $workspace,
        private readonly AppSettings $settings,
        private readonly ContentQuestion $question,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $gig,
        private readonly float $batchEvery = 0.05,
    ) {
        parent::__construct($workspace);
    }

    /**
     * Ask how to compare the selection of a tab, and do it.
     */
    public function ask(Tab $tab): void
    {
        if ($this->question->isAsking()) {
            return;
        }

        $comparison = $tab->content;
        $counter = new SelectionCounter($this->workspace, $tab, $this->loop);
        $counter->start();

        $this->question->ask($counter, $this->settings->lastContentMethod() ?? Method::RULES, function (?ContentAnswer $answer) use ($tab, $comparison, $counter): void {
            $counter->stop();

            if (! is_null($answer) && $tab->content === $comparison) {
                $this->settings->rememberContentCompareChoice(new ContentCompareChoice($answer->method));
                $this->start($tab, $answer);
            }
        });
    }

    /**
     * Compare what is selected in a tab now.
     */
    public function start(Tab $tab, ContentAnswer $answer): ContentRun
    {
        $comparison = $tab->content;
        $run = new Run(
            $comparison->tree,
            $answer->method,
            $this->pool,
            $this->loop,
            $this->gig,
            fn () => $this->workspace->touch($tab),
            batchEvery: $this->batchEvery,
        );
        $shown = new ContentRun($run);

        $comparison->notify(null);
        $this->follow($tab, $shown, $run);
        $run->start($comparison->selection, $answer->includeHidden);
        $this->workspace->touch($tab);

        return $shown;
    }

    /**
     * What a run found is kept with the comparison, so that it can be told of the rows.
     */
    protected function progressed(FolderComparison $comparison, ShownRun $shown, array $rows): void
    {
        $comparison->found($rows, $shown->run);
    }

    /**
     * Listings may have arrived that a run waits for.
     */
    protected function tabChanged(ShownRun $shown): void
    {
        $shown->run->foldersRead();
    }

    protected function over(Tab $tab, FolderComparison $comparison, ShownRun $shown): void
    {
        // Under a display filter rows have gone, and a command must not act on what cannot be seen.
        $comparison->selection->keepVisible();
        $this->workspace->touch($tab);
    }
}
