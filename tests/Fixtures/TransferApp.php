<?php

namespace Tests\Fixtures;

use App\Folders\Deletion\Task as DeletionTask;
use App\Folders\Row;
use App\Folders\Settings;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Task;
use App\Gigs\CompareContents;
use App\Gigs\DeleteItem;
use App\Gigs\ReadFolder;
use App\Gigs\RemoveEmptyFolders;
use App\Gigs\TransferItem;
use App\Sessions\AppSettings;
use App\Sessions\FolderSettings;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Workspace\ContentCompare;
use App\Workspace\DeletionRun;
use App\Workspace\Deletions;
use App\Workspace\FolderComparison;
use App\Workspace\FolderReader;
use App\Workspace\Tab;
use App\Workspace\TransferRun;
use App\Workspace\Transfers;
use App\Workspace\Workspace;
use RuntimeException;

/**
 * A workspace that copies, moves and deletes real files in two folders of a test, with everything a worker
 * does done here. `StoredApp` has to be booted.
 */
class TransferApp
{
    public readonly TwoFolders $folders;

    public readonly TurnedLoop $loop;

    /** Lists folders. */
    public readonly GigPool $readers;

    /** Copies and moves. */
    public readonly GigPool $workers;

    public readonly Workspace $workspace;

    public readonly AnsweredTransferQuestion $question;

    public readonly AnsweredContentQuestion $contentQuestion;

    public readonly ContentCompare $contents;

    public readonly Transfers $transfers;

    public readonly AnsweredDeleteQuestion $deleteQuestion;

    /** A folder beside the two, which takes what is deleted into the trash. */
    public readonly FolderTrash $trash;

    public readonly Deletions $deletions;

    public readonly AppSettings $settings;

    private readonly FolderReader $reader;

    public function __construct()
    {
        $this->folders = new TwoFolders;
        $this->loop = TurnedLoop::make();
        $this->readers = new GigPool($this->loop);
        $this->workers = new GigPool($this->loop);
        $this->workspace = new Workspace(new Sessions, $settings = $this->settings = new AppSettings);
        $this->question = new AnsweredTransferQuestion;
        $this->contentQuestion = new AnsweredContentQuestion;
        $this->contents = new ContentCompare(
            $this->workspace, $settings, $this->contentQuestion, $this->workers, $this->loop, fn (mixed ...$pair) => new CompareContents(...$pair), batchEvery: 0.0,
        );
        $this->transfers = new Transfers(
            $this->workspace, $this->question, $this->workers, $this->loop,
            fn (Task $task) => new TransferItem($task),
            fn (string $base, array $folders) => new RemoveEmptyFolders($base, $folders),
            batchEvery: 0.0,
        );
        $this->deleteQuestion = new AnsweredDeleteQuestion;
        $this->trash = new FolderTrash($this->folders->folder('trash'));
        $this->deletions = new Deletions(
            $this->workspace, $settings, $this->deleteQuestion, $this->trash, $this->workers, $this->loop,
            fn (DeletionTask $task) => new DeleteItem($task),
            batchEvery: 0.0,
        );
        $this->reader = new FolderReader($this->workspace, $this->readers, $this->loop, fn (string $path, Settings $settings) => new ReadFolder($path, $settings), tellEvery: 0.0);
    }

    /**
     * Compare the two folders in a tab, with every folder open.
     */
    public function open(FolderSettings $settings = new FolderSettings): Tab
    {
        $tab = $this->workspace->start(Session::folders($this->folders->at('left'), $this->folders->at('right'), $settings));
        $this->reader->follow($tab);
        $this->settle();
        $tab->content->tree->openAll();
        $this->workspace->touch($tab);
        $this->settle();

        return $tab;
    }

    /**
     * Open the left folder with no folder on the right yet.
     */
    public function openLeftAlone(): Tab
    {
        $tab = $this->workspace->start(Session::folders($this->folders->at('left'), ''));
        $this->reader->follow($tab);
        $this->settle();

        return $tab;
    }

    public function comparison(): FolderComparison
    {
        return $this->workspace->active->content;
    }

    public function row(string $name): ?Row
    {
        return MemoryFolders::row($this->comparison()->tree, $name);
    }

    public function select(Side $side, string ...$names): void
    {
        $selection = $this->comparison()->selection;
        $selection->clear();
        array_map(fn (string $name) => $selection->toggle($this->row($name), $side), $names);
    }

    /**
     * The selected rows, by their paths.
     *
     * @return list<string>
     */
    public function selected(): array
    {
        $paths = array_map(fn (Row $row) => $row->relativePath(Side::LEFT) ?? $row->relativePath(Side::RIGHT), $this->comparison()->selection->rows());
        sort($paths);

        return $paths;
    }

    /**
     * Ask to copy or move the selection, agree, and wait until it is done and the rows are right again.
     */
    public function carryOut(Action $action, Side $to): TransferRun
    {
        $this->begin($action, $to);
        $this->settle();

        return $this->comparison()->runs[0];
    }

    /**
     * Ask to delete the selection, agree, and wait until it is done and the rows are right again.
     *
     * @param  bool|null  $toTrash  Null leaves the trash as it was offered.
     */
    public function delete(?bool $toTrash = null): DeletionRun
    {
        $this->deletions->ask($this->workspace->active);
        $this->settle();
        $this->deleteQuestion->agree($toTrash);
        $this->settle();

        return $this->comparison()->runs[0];
    }

    /**
     * Ask and agree, and go no further.
     */
    public function begin(Action $action, Side $to): void
    {
        $this->transfers->ask($this->workspace->active, $action, $to);
        $this->settle();
        $this->question->agree();
    }

    /**
     * Turn the loop until nothing is on its way that is not held.
     */
    public function settle(): void
    {
        $quiet = 0;

        for ($turn = 0; $quiet < 8; $turn++) {
            if ($turn > 20_000) {
                throw new RuntimeException('It did not come to an end.');
            }

            $before = [count($this->readers->gigs), count($this->workers->gigs)];
            $this->loop->turns(1);
            $quiet = $before === [count($this->readers->gigs), count($this->workers->gigs)] ? $quiet + 1 : 0;
        }
    }

    public function remove(): void
    {
        $this->folders->remove();
    }
}
