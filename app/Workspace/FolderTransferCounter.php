<?php

namespace App\Workspace;

use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Folders\Transfers\FolderPlan;
use App\Folders\Transfers\Structure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Makes the plan for copying or moving the selection of one side to a folder outside the comparison, while the
 * user is asked about it. The folders are read again first.
 *
 * @property-read FolderPlan $count
 */
class FolderTransferCounter extends Counter
{
    public private(set) string $folder = '';

    public private(set) Structure $structure = Structure::RELATIVE;

    public function __construct(
        Workspace $workspace,
        Tab $tab,
        LoopInterface $loop,
        public readonly Action $action,
        public readonly Side $from,
        int $rowsATurn = 2000,
    ) {
        parent::__construct($workspace, $tab, $loop, $rowsATurn);
    }

    public function goTo(string $folder): void
    {
        if ($folder !== $this->folder) {
            $this->folder = $folder;
            $this->countAgain();
        }
    }

    public function layOut(Structure $structure): void
    {
        if ($structure !== $this->structure) {
            $this->structure = $structure;
            $this->countAgain();
        }
    }

    /**
     * The plan the user can agree to, or null while it is being made.
     */
    public function plan(): ?FolderPlan
    {
        return $this->isCounting() ? null : $this->count;
    }

    protected function fresh(): FolderPlan
    {
        return new FolderPlan(
            $this->comparison->tree, $this->comparison->selection, $this->action, $this->from, $this->folder, $this->structure, $this->includeHidden,
        );
    }

    protected function begin(): void
    {
        $this->readAgainFirst();
    }

    protected function canCount(): bool
    {
        return ! $this->comparison->tree->isReading();
    }
}
