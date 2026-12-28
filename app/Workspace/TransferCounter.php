<?php

namespace App\Workspace;

use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\Plan;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Finds out what copying or moving the selection comes to. Its count is a `Plan`.
 *
 * The folders concerned are read again first, on both sides, because the user is told what will be
 * replaced and which of that is newer, and that has to be so now and not when the tab was opened.
 */
class TransferCounter extends Counter
{
    public function __construct(
        Workspace $workspace,
        Tab $tab,
        LoopInterface $loop,
        public readonly Action $action,
        public readonly Side $to,
        int $rowsATurn = 2000,
    ) {
        parent::__construct($workspace, $tab, $loop, $rowsATurn);
    }

    /**
     * The plan the user can agree to, or null while it is being made.
     */
    public function plan(): ?Plan
    {
        return $this->isCounting() ? null : $this->count;
    }

    protected function fresh(): Plan
    {
        return new Plan($this->comparison->tree, $this->comparison->selection, $this->action, $this->to, $this->includeHidden);
    }

    protected function begin(): void
    {
        $tree = $this->comparison->tree;
        $rows = $this->comparison->selection->rows();
        $tree->readAgain(array_map(fn (Row $row) => $row->parent, $rows));
        $tree->refresh($rows);
        $this->awaitFolders();

        if ($this->canCount()) {
            $this->countOn();
        }
    }

    protected function canCount(): bool
    {
        return ! $this->comparison->tree->isReading();
    }
}
