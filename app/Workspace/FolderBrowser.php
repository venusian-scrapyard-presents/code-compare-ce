<?php

namespace App\Workspace;

use App\Folders\DisplayFilter;
use App\Folders\FolderDisplay;
use App\Folders\NameFilter;
use App\Folders\Names;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\SortColumn;
use App\Sessions\Columns;
use App\Sessions\Session;

/**
 * What the pointer and the keyboard do to a folder comparison, apart from the commands. A view says which
 * row and side were meant; null for the side means both, as on the gutter.
 */
class FolderBrowser
{
    /** What has been typed to find a name, and when the last of it was, in seconds. */
    private string $typed = '';

    private float $typedAt = 0.0;

    /**
     * @param  float  $pause  Seconds without typing after which typing starts a new name.
     */
    public function __construct(
        private readonly Workspace $workspace,
        private readonly Tab $tab,
        private readonly float $pause = 1.0,
    ) {}

    /**
     * Press the button on a row: select it, extend the selection to it, or begin a group there that is
     * added to the selection or removed from it.
     */
    public function click(Row $row, ?Side $side, bool $extend = false, bool $toggle = false): void
    {
        $comparison = $this->comparison();
        $comparison->notify(null);

        match (true) {
            $extend => $comparison->selection->extendTo($row, $side),
            $toggle => $comparison->selection->toggle($row, $side),
            default => $comparison->selection->select($row, $side),
        };

        $comparison->reveal();
    }

    /**
     * Go on from a press with the button held. Past an end of the list, the row at that end is meant.
     */
    public function swipe(int $position, ?Side $side): void
    {
        $comparison = $this->comparison();
        $row = $this->rowAt($position);

        if (! is_null($row)) {
            $comparison->selection->swipeTo($row, $side);
            $comparison->reveal();
        }
    }

    /**
     * Click a row for its menu. A selection that holds the row on the side that was clicked stays, and on
     * the gutter one that holds it on both. Otherwise the row becomes the selection, on that side.
     */
    public function clickForMenu(Row $row, ?Side $side): void
    {
        $selection = $this->comparison()->selection;
        $this->comparison()->notify(null);

        // The menu offers what can be done from the side that was clicked, so the row has to be selected there.
        $isSelectedThere = array_all(is_null($side) ? Side::cases() : [$side], fn (Side $clicked) => $selection->has($row, $clicked));

        if (! $isSelectedThere) {
            $this->click($row, $side);
        }
    }

    /**
     * Compare the item that waits for another with a row on a side, in a tab of their own. Only two files go
     * together, or two folders.
     */
    public function compareNext(Row $row, Side $side): void
    {
        $comparison = $this->comparison();
        [$first, $firstSide] = $comparison->comparesNext;
        $paths = [$comparison->tree->path($first, $firstSide), $comparison->tree->path($row, $side)];

        if (is_null($paths[1]) || $first->isFolder() !== $row->isFolder() || $paths[0] === $paths[1]) {
            $comparison->notify(match (true) {
                is_null($paths[1]) => 'There is nothing on that side to compare with.',
                $paths[0] === $paths[1] => 'This is the same item. Click another one, or press Escape.',
                default => 'A file and a folder cannot be compared. Click '.($first->isFolder() ? 'a folder' : 'a file').', or press Escape.',
            });
            $this->workspace->touch($this->tab);

            return;
        }

        $comparison->comparesNext = null;
        $comparison->notify(null);
        $this->workspace->touch($this->tab);
        $this->workspace->start($row->isFolder() ? Session::folders(...$paths) : $this->workspace->textSession(...$paths));
    }

    /**
     * Wait no more for a second item to compare with.
     */
    public function leaveComparing(): void
    {
        if (! is_null($this->comparison()->comparesNext)) {
            $this->comparison()->comparesNext = null;
            $this->comparison()->notify(null);
            $this->workspace->touch($this->tab);
        }
    }

    /**
     * Click where there is no row.
     */
    public function clickNothing(): void
    {
        $this->comparison()->notify(null);
        $this->comparison()->selection?->clear();
    }

    /**
     * Go a number of rows down, or up when it is negative, on the side the current row is selected on.
     */
    public function move(int $rows, bool $extend = false): void
    {
        $comparison = $this->comparison();
        $current = $this->current();
        $from = is_null($current) ? null : $comparison->tree->positionOf($current);

        // With nothing to go on from, any move begins at the top.
        $this->moveTo(is_null($from) ? 0 : $from + $rows, $extend);
    }

    /**
     * Go to a row by its place in the list, or to the nearest there is.
     */
    public function moveTo(int $position, bool $extend = false): void
    {
        $comparison = $this->comparison();
        $comparison->notify(null);
        $row = $this->rowAt($position);

        if (is_null($row)) {
            return;
        }

        $current = $comparison->selection->current();
        $side = is_null($current) ? Side::LEFT : $comparison->sideOf($current);

        $extend
            ? $comparison->selection->extendTo($row, $side)
            : $comparison->selection->select($row, $side);
        $comparison->reveal();
    }

    /**
     * Go a page down, or up for -1.
     */
    public function page(int $direction, bool $extend = false): void
    {
        $this->move($direction * $this->comparison()->viewport->page(), $extend);
    }

    /**
     * Right: open a closed folder, or go to the right side.
     */
    public function right(): void
    {
        $comparison = $this->comparison();

        if (is_null($current = $this->current())) {
            return;
        }

        if ($current->isFolder() && ! $current->isOpen) {
            $comparison->notify(null);
            $comparison->tree->open($current);
            $this->workspace->touch($this->tab);
        } else {
            $this->click($current, Side::RIGHT);
        }
    }

    /**
     * Left: close an open folder, or go to the left side, or from there to the folder above.
     */
    public function left(): void
    {
        $comparison = $this->comparison();

        if (is_null($current = $this->current())) {
            return;
        }

        if ($current->isFolder() && ($current->isOpen || $current->opensWhenRead)) {
            $this->toggle($current);
        } elseif ($comparison->sideOf($current) === Side::RIGHT) {
            $this->click($current, Side::LEFT);
        } elseif ($current->level > 0) {
            $this->click($current->parent, $comparison->sideOf($current));
        }
    }

    /**
     * Open or close a folder on both sides.
     */
    public function toggle(Row $folder): void
    {
        $comparison = $this->comparison();
        $comparison->notify(null);
        $comparison->tree->toggle($folder);

        if (! $folder->isOpen) {
            $comparison->rowsHidden();
        }

        $this->workspace->touch($this->tab);
    }

    /**
     * Type part of a name: goes to the next visible row whose name begins with what was typed.
     *
     * @param  float  $now  In seconds.
     */
    public function type(string $text, float $now): void
    {
        $isNew = $this->typed === '' || $now - $this->typedAt > $this->pause;

        // Space means nothing by itself, but can be part of a name.
        if (is_null($this->comparison()->tree) || ($isNew && trim($text) === '')) {
            return;
        }

        $this->typed = ($isNew ? '' : $this->typed).$text;
        $this->typedAt = $now;
        $wanted = Names::composed(Names::withoutCase($this->typed));

        $tree = $this->comparison()->tree;
        $current = $this->current();
        $side = is_null($current) ? Side::LEFT : $this->comparison()->sideOf($current) ?? Side::LEFT;
        $count = $tree->visibleCount();
        $at = is_null($current) ? null : $tree->positionOf($current);

        // The first letter leaves the current row; the ones after it may still fit it.
        $from = is_null($at) ? 0 : $at + ($isNew ? 1 : 0);
        $rows = $tree->visible(0, $count);

        for ($step = 0; $step < $count; $step++) {
            $position = ($from + $step) % $count;
            $name = $rows[$position]->entry($side)?->name;

            if (! is_null($name) && str_starts_with(Names::composed(Names::withoutCase($name)), $wanted)) {
                $this->moveTo($position);

                return;
            }
        }
    }

    /**
     * Click a column's header: sort by it on that side, or reverse the order.
     */
    public function sortBy(SortColumn $column, Side $side): void
    {
        $comparison = $this->comparison();
        $settings = $comparison->session->settings;
        $order = $settings->sort->clicked($column, $side);

        $comparison->tree?->sort($order);
        $this->workspace->changeSession($this->tab, $comparison->session->with($settings->with(sort: $order)));
    }

    /**
     * Change some of the filters, each by its name in Filters. Rows they hide leave the selection.
     */
    public function filter(DisplayFilter|NameFilter|FolderDisplay ...$changes): void
    {
        $comparison = $this->comparison();
        $settings = $comparison->session->settings;
        $filters = $settings->filters->with(...$changes);

        $comparison->notify(null);

        if (! is_null($comparison->tree)) {
            $comparison->tree->applyFilters($filters);
            $comparison->rowsHidden();
        }

        $this->workspace->changeSession($this->tab, $comparison->session->with($settings->with(filters: $filters)));
    }

    /**
     * Compare only the files and folders that masks let in, as a person types them.
     */
    public function filterNames(string $masks): void
    {
        $this->filter(names: NameFilter::ofTyped($masks));
    }

    public function resizeColumns(Columns $columns): void
    {
        $session = $this->comparison()->session;
        $this->workspace->changeSession($this->tab, $session->with($session->settings->with(columns: $columns)));
    }

    /**
     * Compare another folder on one side. The folder there now is read again.
     */
    public function compare(Side $side, string $path): void
    {
        $session = $this->comparison()->session;
        $path = Session::typedPath($path);

        $this->compareBoth(
            $side === Side::LEFT ? $path : $session->left,
            $side === Side::RIGHT ? $path : $session->right,
        );
    }

    /**
     * Take what was dropped on a side: one folder for that side, or two for both. Anything else is
     * refused with a notice.
     *
     * @param  list<string>  $paths
     */
    public function drop(Side $side, array $paths): void
    {
        $folders = array_filter($paths, is_dir(...));

        if (count($folders) !== count($paths) || ! in_array(count($paths), [1, 2], true)) {
            $this->comparison()->notify('Drop one folder to compare it on that side, or two to compare them with each other.');
            $this->workspace->touch($this->tab);
        } elseif (count($paths) === 2) {
            $this->compareBoth(Session::path($paths[0]), Session::path($paths[1]));
        } else {
            $this->compare($side, $paths[0]);
        }
    }

    private function compareBoth(string $left, string $right): void
    {
        $comparison = $this->comparison();
        $comparison->notify(null);

        if ($comparison->session->left === $left && $comparison->session->right === $right) {
            $comparison->tree?->refresh();
            $this->workspace->touch($this->tab);

            return;
        }

        if ($comparison->transfers()) {
            $comparison->notify('Files are being copied or moved between these folders. Wait for that to end, or stop it first.');
            $this->workspace->touch($this->tab);

            return;
        }

        $session = Session::folders($left, $right, $comparison->session->settings);
        $this->workspace->changeSession($this->tab, $session);
    }

    /**
     * The row last moved to, or the folder that hides it.
     */
    private function current(): ?Row
    {
        $current = $this->comparison()->selection?->current();

        return is_null($current) ? null : $this->comparison()->nearestShown($current);
    }

    private function rowAt(int $position): ?Row
    {
        $tree = $this->comparison()->tree;
        $last = ($tree?->visibleCount() ?? 0) - 1;

        return $last < 0 ? null : $tree->visible(min($last, max(0, $position)), 1)[0];
    }

    /**
     * What the tab shows now, which is another comparison once a folder was changed.
     */
    private function comparison(): FolderComparison
    {
        return $this->tab->content;
    }
}
