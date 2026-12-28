<?php

namespace App\Workspace;

use App\Folders\ContentResult;
use App\Folders\Entry;
use App\Folders\EntryKind;
use App\Folders\KeptView;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Outcome;
use App\Folders\Transfers\Run;
use App\Folders\Tree;
use Closure;

/**
 * Makes the rows of a folder comparison true again after files were copied, moved or deleted: the folders
 * concerned are read once more, what was selected and open is so again, and a file that was copied counts as
 * compared, since its copy was checked byte for byte.
 */
class TransferredRows
{
    /** @var array<int, array{Tab, Tree, KeptView, list<Row>, Closure(KeptView): void}> What waits for folders to be read, by the tab's id. The rows are folders that must be read once more after that, and the closure is what is done at the end. */
    private array $waiting = [];

    public function __construct(private readonly Workspace $workspace)
    {
        $workspace->onChange(function (Change $change, Tab $tab): void {
            $this->heard($tab);
        });
    }

    /**
     * A run has ended in a tab that still shows its comparison.
     */
    public function lookAgain(Tab $tab, Run $run): void
    {
        $this->readAgain($tab, $run->plan->tree, $this->folders($run), fn (KeptView $kept) => $this->finish($tab, $run, $kept));
    }

    /**
     * Have folders read once more whose listings have changed, in a tab that still shows the comparison, and
     * put the selection and the open folders back.
     *
     * @param  list<Row>  $folders  Those nearer the top first.
     * @param  (Closure(KeptView): void)|null  $finish  What is done before the rows are shown again.
     */
    public function readAgain(Tab $tab, Tree $tree, array $folders, ?Closure $finish = null): void
    {
        // A folder that is being read already may have been listed before its files changed.
        $early = array_values(array_filter($folders, fn (Row $folder) => $folder->isBeingRead()));
        $this->waiting[$tab->id] = [$tab, $tree, new KeptView($tree, $tab->content->selection), $early, $finish ?? fn () => null];
        $tree->readAgain($folders);
        $this->workspace->touch($tab);
    }

    private function heard(Tab $tab): void
    {
        [$of, $tree, $kept, $early, $finish] = $this->waiting[$tab->id] ?? [null, null, null, [], null];

        if ($of !== $tab) {
            return;
        }

        if (! $tab->content instanceof FolderComparison || $tab->content->tree !== $tree) {
            unset($this->waiting[$tab->id]);
        } elseif ($tree->isReading()) {
            return;
        } elseif ($early !== []) {
            $this->waiting[$tab->id] = [$tab, $tree, $kept, [], $finish];
            $tree->readAgain($early);
            $this->workspace->touch($tab);
        } elseif (! $kept->restore()) {
            unset($this->waiting[$tab->id]);
            $finish($kept);

            // Under a display filter rows have gone, and a command must not act on what cannot be seen.
            $tab->content->selection->keepVisible();
            $this->workspace->touch($tab);
        } else {
            $this->workspace->touch($tab);
        }
    }

    /**
     * The folders whose listings have changed, those nearer the top first. Where a folder was made or taken
     * away, the one that holds it is among them.
     *
     * @return list<Row>
     */
    private function folders(Run $run): array
    {
        $to = $run->plan->to;
        $folders = [];

        foreach ($run->attempted() as [$item]) {
            for ($folder = $item->row->parent; ! is_null($folder); $folder = $folder->parent) {
                $folders[$folder->id] = $folder;

                if ($run->plan->action === Action::COPY && ! is_null($folder->entry($to))) {
                    break;
                }
            }
        }

        usort($folders, fn (Row $one, Row $other) => $one->level <=> $other->level);

        return $folders;
    }

    private function finish(Tab $tab, Run $run, KeptView $kept): void
    {
        $tree = $run->plan->tree;

        if ($run->plan->action === Action::COPY) {
            foreach ($run->attempted() as [$item, $outcome]) {
                $row = $item->kind === EntryKind::FILE && $outcome->isDone() ? $kept->successor($item->row) : null;

                if (! is_null($row) && $this->holds($row, $outcome)) {
                    $tree->record($row, ContentResult::BINARY_SAME);
                }
            }
        }
    }

    /**
     * Whether both files of a row are still as the worker left them.
     */
    private function holds(Row $row, Outcome $outcome): bool
    {
        return array_all(array_map($row->entry(...), Side::cases()), fn (?Entry $entry) => $entry?->kind === EntryKind::FILE
            && $entry->size === $outcome->size
            && (int) floor($entry->modified ?? 0) === $outcome->modified);
    }
}
