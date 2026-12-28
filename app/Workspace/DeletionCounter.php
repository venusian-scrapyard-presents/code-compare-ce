<?php

namespace App\Workspace;

use App\Folders\Deletion\Plan;
use App\Folders\Row;
use App\Folders\Side;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Finds out what deleting the selection comes to. Its count is a `Plan`.
 *
 * The folders concerned are read again first, because the user is told what goes, and that has to be so now
 * and not when the tab was opened.
 */
class DeletionCounter extends Counter
{
    /** @var list<Side> The sides something is deleted on. */
    public private(set) array $sides;

    /** @var list<Side> The sides something is selected on that is there. */
    public readonly array $offered;

    public function __construct(
        Workspace $workspace,
        Tab $tab,
        LoopInterface $loop,
        int $rowsATurn = 2000,
    ) {
        $this->offered = array_values(array_filter(Side::cases(), $tab->content->hasSelectedOn(...)));
        $this->sides = $this->offered;

        parent::__construct($workspace, $tab, $loop, $rowsATurn);
    }

    /**
     * The plan the user can agree to, or null while it is being made.
     */
    public function plan(): ?Plan
    {
        return $this->isCounting() ? null : $this->count;
    }

    /**
     * Say whether a side is deleted on. Only a side that was offered can be.
     */
    public function choose(Side $side, bool $isChosen): void
    {
        $sides = array_values(array_filter(
            $this->offered,
            fn (Side $offered) => $offered === $side ? $isChosen : in_array($offered, $this->sides, true),
        ));

        if ($sides !== $this->sides) {
            $this->sides = $sides;
            $this->countAgain();
        }
    }

    protected function fresh(): Plan
    {
        return new Plan($this->comparison->tree, $this->comparison->selection, $this->sides, $this->includeHidden);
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
