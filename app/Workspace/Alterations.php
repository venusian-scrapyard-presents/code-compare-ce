<?php

namespace App\Workspace;

use App\Folders\Alterations\Alteration;
use App\Folders\Alterations\Item;
use App\Folders\Alterations\Renaming;
use App\Folders\Alterations\Run;
use App\Folders\Alterations\Work;
use App\Workspace\Forms\NewFolderForm;
use App\Workspace\Forms\PermissionsForm;
use App\Workspace\Forms\RenameForm;
use App\Workspace\Forms\TouchForm;
use Closure;
use DateTimeZone;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Renames, makes and changes files and folders of a folder comparison where they are: has the user say how, has
 * the workers do it, and then has the rows looked at again.
 */
class Alterations extends TabRuns
{
    private readonly TransferredRows $rows;

    /**
     * @param  Closure(Alteration): ShouldPool  $gig  Makes the gig that carries one out.
     * @param  DateTimeZone  $zone  The one that times are shown in, and are typed in.
     * @param  float  $batchEvery  The shortest time between two calls to the listeners, in seconds.
     */
    public function __construct(
        Workspace $workspace,
        private readonly FolderQuestion $question,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $gig,
        private readonly DateTimeZone $zone,
        private readonly float $batchEvery = 0.05,
    ) {
        $this->rows = new TransferredRows($workspace);
        parent::__construct($workspace);
    }

    public function rename(Tab $tab): void
    {
        $this->ask($tab, FolderDialog::RENAME, Work::RENAME, fn (FolderComparison $folders) => new RenameForm($folders->tree, $folders->picked()));
    }

    public function changeAttributes(Tab $tab): void
    {
        $this->ask($tab, FolderDialog::PERMISSIONS, Work::PERMISSIONS, fn (FolderComparison $folders) => new PermissionsForm($folders->tree, $folders->picked()));
    }

    public function touch(Tab $tab): void
    {
        $this->ask($tab, FolderDialog::TOUCH, Work::TOUCH, fn (FolderComparison $folders) => new TouchForm($folders->tree, $folders->picked(), $this->zone));
    }

    public function makeFolder(Tab $tab): void
    {
        $this->ask($tab, FolderDialog::NEW_FOLDER, Work::NEW_FOLDER, fn (FolderComparison $folders) => new NewFolderForm($folders));
    }

    /**
     * @param  Closure(FolderComparison): (RenameForm|PermissionsForm|TouchForm|NewFolderForm)  $form
     */
    private function ask(Tab $tab, FolderDialog $dialog, Work $work, Closure $form): void
    {
        $folders = $tab->content;

        if ($this->question->isAsking() || $folders->isRunning()) {
            return;
        }

        $folders->notify(null);
        $filled = $form($folders);

        $this->question->ask($dialog, $filled, function (bool $agreed) use ($tab, $folders, $work, $filled): void {
            if ($agreed && $filled->canStart() && $tab->content === $folders && ! $folders->isRunning()) {
                $this->start($tab, $work, $filled->items());
            }
        });
    }

    /**
     * @param  list<Item>  $items
     */
    private function start(Tab $tab, Work $work, array $items): void
    {
        $run = new Run($work, $items, $this->pool, $this->loop, $this->gig, $this->batchEvery);

        $this->follow($tab, new AlterationRun($run), $run);
        $run->start();
        $this->workspace->touch($tab);
    }

    protected function over(Tab $tab, FolderComparison $comparison, ShownRun $shown): void
    {
        $this->rows->readAgain($tab, $comparison->tree, $shown->run->folders(), fn () => $this->selectNew($comparison, $shown->run));
    }

    /**
     * Select what has a new name or is new, since the rows that were selected are gone.
     */
    private function selectNew(FolderComparison $folders, Run $run): void
    {
        foreach ($run->done() as $item) {
            $path = match (true) {
                $item->alteration instanceof Renaming => ltrim(dirname("/{$item->alteration->path}").'/'.$item->alteration->name, '/'),
                $run->work === Work::NEW_FOLDER => $item->alteration->path,
                default => null,
            };

            if (! is_null($path) && ! is_null($row = $folders->tree->at($path, $item->side))) {
                $folders->selection->add($row, $item->side);
            }
        }
    }
}
