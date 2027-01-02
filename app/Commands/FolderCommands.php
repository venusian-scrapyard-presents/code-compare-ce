<?php

namespace App\Commands;

use App\Folders\DisplayFilter;
use App\Folders\EntryKind;
use App\Folders\FolderDisplay;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Status;
use App\Folders\Transfers\Action;
use App\Folders\Tree;
use App\Sessions\Session;
use App\Workspace\ContentCompare;
use App\Workspace\Deletions;
use App\Workspace\FolderBrowser;
use App\Workspace\FolderComparison;
use App\Workspace\TabKind;
use App\Workspace\Transfers;
use App\Workspace\Workspace;
use Closure;

/**
 * The commands on a folder comparison. Only those that copy, move and delete change files on disk, and they
 * ask first.
 */
class FolderCommands
{
    /**
     * @return list<Command>
     */
    public static function all(ContentCompare $contents, Transfers $transfers, Deletions $deletions): array
    {
        return [
            ...self::selecting(),
            ...self::showing(),
            ...self::expanding(),
            ...self::acting($contents, $transfers, $deletions),
        ];
    }

    /**
     * The ids in a row's context menu, in their order. A line is drawn between the lists. The order is
     * fixed, so that the hand finds each item where it was.
     *
     * @param  FolderComparison|null  $folders  The comparison the menu is for. It then has only the commands
     *                                          that copy and move away from a side that is selected, and
     *                                          those on folders only when a folder is selected.
     * @return list<list<string|Submenu>>
     */
    public static function contextMenu(?FolderComparison $folders = null): array
    {
        $sides = array_filter(Side::cases(), fn (Side $to) => is_null($folders) || ($folders->session->isComplete() && $folders->hasSelectedFor($to)));
        $transfers = fn (Action $action) => array_map(fn (Side $to) => self::transferId($action, $to), $sides);
        $hasFolder = is_null($folders) || array_any($folders->selection->rows(), fn (Row $row) => $row->isFolder());

        return [
            ...($hasFolder ? [['folders.open-folder', 'folders.close-folder', 'folders.open-subfolders', 'folders.close-subfolders']] : []),
            ['folders.open-row', FileCommands::openWith(), 'folders.compare-to'],
            [
                'folders.compare-contents', ...$transfers(Action::COPY), ...$transfers(Action::MOVE),
                'folders.copy-to-folder', 'folders.move-to-folder', 'folders.delete', 'folders.rename', 'folders.attributes',
                'folders.touch', 'folders.exclude', 'folders.new-folder', 'folders.copy-filename', 'folders.ignored',
                'folders.refresh-selection', 'folders.file-compare-report',
            ],
            [FileCommands::synchronize()],
        ];
    }

    private static function transferId(Action $action, Side $to): string
    {
        return "folders.{$action->verb()}-{$to->word()}";
    }

    /**
     * @return list<Command>
     */
    private static function selecting(): array
    {
        $hasRows = fn (FolderComparison $folders) => $folders->tree->visibleCount() > 0;
        $hasSelection = fn (FolderComparison $folders) => ! $folders->selection->isEmpty();
        $select = fn (string $id, string $title, Closure $run, Closure $enabled, mixed ...$more) => self::command(
            $id, $title, Group::EDIT, self::touching($run), $enabled, ...$more,
        );

        return [
            self::command(
                'folders.select-all', 'Select All Rows', null,
                self::touching(fn (FolderComparison $folders) => $folders->selection->selectAll()), $hasRows,
                shortcut: 'Primary+A', replaces: 'standard.select-all',
            ),
            $select('folders.select-all-files', 'Select All Files', fn (FolderComparison $folders) => $folders->selection->selectAllFiles(), $hasRows, shortcut: 'Primary+Shift+A'),
            $select('folders.select-left', 'Select Left Side Only', fn (FolderComparison $folders) => $folders->selection->limitTo(Side::LEFT), $hasSelection),
            $select('folders.select-right', 'Select Right Side Only', fn (FolderComparison $folders) => $folders->selection->limitTo(Side::RIGHT), $hasSelection),
            $select('folders.invert-selection', 'Invert Selection', fn (FolderComparison $folders) => $folders->selection->invert(), $hasRows),
        ];
    }

    /**
     * @return list<Command>
     */
    private static function showing(): array
    {
        $filter = fn (string $id, string $title, DisplayFilter $filter, ?string $shortcut = null) => new Command(
            id: $id,
            title: $title,
            // Those without keys are in the menu of the button Diffs.
            group: is_null($shortcut) ? null : Group::VIEW,
            run: fn (Workspace $workspace) => self::show($workspace, display: $filter),
            shortcut: $shortcut,
            tab: TabKind::FOLDERS,
            checked: fn (Workspace $workspace) => $workspace->folders()->session->settings->filters->display === $filter,
        );
        $folders = fn (string $id, string $title, FolderDisplay $display, bool $first = false) => new Command(
            id: $id,
            title: $title,
            group: Group::VIEW,
            run: fn (Workspace $workspace) => self::show($workspace, folders: $display),
            tab: TabKind::FOLDERS,
            checked: fn (Workspace $workspace) => $workspace->folders()->session->settings->filters->folders === $display,
            beginsSection: $first,
        );

        return [
            $filter('folders.show-all', 'Show All', DisplayFilter::ALL, 'Primary+1'),
            $filter('folders.show-differences', 'Show Differences', DisplayFilter::DIFFERENCES, 'Primary+2'),
            $filter('folders.show-same', 'Show Same', DisplayFilter::SAME, 'Primary+3'),
            $filter('folders.show-differences-no-orphans', 'Show Differences but No Orphans', DisplayFilter::DIFFERENCES_NO_ORPHANS),
            $filter('folders.show-no-orphans', 'Show No Orphans', DisplayFilter::NO_ORPHANS),
            $filter('folders.show-orphans', 'Show Orphans', DisplayFilter::ORPHANS),
            $filter('folders.show-left-newer', 'Show Left Newer', DisplayFilter::LEFT_NEWER),
            $filter('folders.show-left-newer-orphans', 'Show Left Newer and Left Orphans', DisplayFilter::LEFT_NEWER_AND_ORPHANS),
            $filter('folders.show-left-orphans', 'Show Left Orphans', DisplayFilter::LEFT_ORPHANS),
            $filter('folders.show-right-newer', 'Show Right Newer', DisplayFilter::RIGHT_NEWER),
            $filter('folders.show-right-newer-orphans', 'Show Right Newer and Right Orphans', DisplayFilter::RIGHT_NEWER_AND_ORPHANS),
            $filter('folders.show-right-orphans', 'Show Right Orphans', DisplayFilter::RIGHT_ORPHANS),
            new Command(
                id: 'folders.ignore-unimportant',
                title: 'Ignore Unimportant Differences',
                group: Group::VIEW,
                run: self::ignoreUnimportant(...),
                tab: TabKind::FOLDERS,
                checked: fn (Workspace $workspace) => $workspace->folders()->session->settings->comparison->ignoreUnimportant,
                beginsSection: true,
            ),
            $folders('folders.always-show-folders', 'Always Show Folders', FolderDisplay::ALWAYS, first: true),
            $folders('folders.compare-structure', 'Compare Files and Folder Structure', FolderDisplay::STRUCTURE),
            $folders('folders.only-files', 'Only Compare Files', FolderDisplay::FILES),
        ];
    }

    /**
     * @return list<Command>
     */
    private static function expanding(): array
    {
        $onFolders = fn (string $id, string $title, Closure $wanted, Closure $act, bool $hides, bool $first = false) => self::command(
            $id,
            $title,
            Group::VIEW,
            self::touching(function (FolderComparison $folders) use ($wanted, $act, $hides): void {
                array_map(fn (Row $row) => $act($folders->tree, $row), array_filter($folders->selection->rows(), $wanted));

                if ($hides) {
                    $folders->rowsHidden();
                }
            }),
            fn (FolderComparison $folders) => array_any($folders->selection->rows(), $wanted),
            beginsSection: $first,
        );
        $isClosed = fn (Row $row) => $row->isFolder() && ! $row->isOpen && ! $row->opensWhenRead;
        $isOpen = fn (Row $row) => $row->isFolder() && ($row->isOpen || $row->opensWhenRead);
        $hasFolders = fn (FolderComparison $folders) => array_any($folders->tree->root->children, fn (Row $row) => $row->isFolder());

        return [
            $onFolders('folders.open-folder', 'Open Folder', $isClosed, fn (Tree $tree, Row $row) => $tree->open($row), hides: false, first: true),
            $onFolders('folders.close-folder', 'Close Folder', $isOpen, fn (Tree $tree, Row $row) => $tree->close($row), hides: true),
            $onFolders('folders.open-subfolders', 'Open Subfolders', fn (Row $row) => $row->isFolder(), fn (Tree $tree, Row $row) => $tree->openBeneath($row), hides: false),
            $onFolders('folders.close-subfolders', 'Close Subfolders', $isOpen, fn (Tree $tree, Row $row) => $tree->closeBeneath($row), hides: true),
            self::command('folders.expand-all', 'Expand All', Group::VIEW, self::touching(function (FolderComparison $folders): void {
                $folders->tree->openAll();
                $folders->reveal();
            }), $hasFolders, beginsSection: true),
            self::command('folders.collapse-all', 'Collapse All', Group::VIEW, self::touching(function (FolderComparison $folders): void {
                $folders->tree->closeAll();
                $folders->rowsHidden();
            }), $hasFolders),
        ];
    }

    /**
     * @return list<Command>
     */
    private static function acting(ContentCompare $contents, Transfers $transfers, Deletions $deletions): array
    {
        $hasRows = fn (FolderComparison $folders) => $folders->tree->visibleCount() > 0;
        $transfer = fn (Action $action, Side $to) => self::command(
            self::transferId($action, $to),
            "{$action->title()} to ".ucfirst($to->word()).($action === Action::MOVE ? '…' : ''),
            Group::ACTIONS,
            fn (Workspace $workspace) => $transfers->ask($workspace->active, $action, $to),
            fn (FolderComparison $folders) => ! $folders->isRunning() && $folders->session->isComplete() && $folders->hasSelectedFor($to),
        );

        return [
            self::command('folders.open-row', 'Open', Group::ACTIONS, self::open(...), fn (FolderComparison $folders) => ! is_null(self::openable($folders))),
            self::command('folders.compare-contents', 'Compare Contents…', Group::ACTIONS, fn (Workspace $workspace) => $contents->ask($workspace->active), self::canCompareContents(...)),
            $transfer(Action::COPY, Side::LEFT),
            $transfer(Action::COPY, Side::RIGHT),
            $transfer(Action::MOVE, Side::LEFT),
            $transfer(Action::MOVE, Side::RIGHT),
            self::command(
                'folders.delete',
                'Delete…',
                Group::ACTIONS,
                fn (Workspace $workspace) => $deletions->ask($workspace->active),
                // In a path that is being typed, these keys delete to the start of the line.
                fn (FolderComparison $folders) => $folders->hasKeyboard && ! $folders->isRunning() && array_any(Side::cases(), $folders->hasSelectedOn(...)),
                shortcut: 'Primary+Backspace',
            ),
            self::command('folders.next-difference', 'Next Difference', Group::ACTIONS, fn (Workspace $workspace) => self::goToDifference($workspace, 1), $hasRows, shortcut: 'Ctrl+Alt+Down', beginsSection: true),
            self::command('folders.previous-difference', 'Previous Difference', Group::ACTIONS, fn (Workspace $workspace) => self::goToDifference($workspace, -1), $hasRows, shortcut: 'Ctrl+Alt+Up'),
            self::command('folders.refresh', 'Refresh', Group::ACTIONS, self::touching(fn (FolderComparison $folders) => $folders->tree->refresh()), shortcut: 'Primary+R', beginsSection: true),
            self::command(
                'folders.refresh-selection',
                'Refresh Selection',
                Group::ACTIONS,
                self::touching(fn (FolderComparison $folders) => $folders->tree->refresh($folders->selection->rows())),
                fn (FolderComparison $folders) => ! $folders->selection->isEmpty(),
            ),
            self::command('folders.stop', 'Stop', Group::ACTIONS, self::touching(fn (FolderComparison $folders) => $folders->stop()), fn (FolderComparison $folders) => $folders->isWorking()),
            new Command(
                id: 'folders.swap-sides',
                title: 'Swap Sides',
                group: Group::ACTIONS,
                run: self::swap(...),
                tab: TabKind::FOLDERS,
                enabled: fn (Workspace $workspace) => $workspace->folders()->session->left !== $workspace->folders()->session->right
                    && ! $workspace->folders()->transfers(),
                beginsSection: true,
            ),
        ];
    }

    /**
     * A command that needs the comparison to have been begun.
     *
     * @param  Closure(Workspace): mixed  $run
     * @param  (Closure(FolderComparison): bool)|null  $enabled
     */
    private static function command(
        string $id,
        string $title,
        ?Group $group,
        Closure $run,
        ?Closure $enabled = null,
        ?string $shortcut = null,
        bool $beginsSection = false,
        ?string $replaces = null,
    ): Command {
        return new Command(
            id: $id,
            title: $title,
            group: $group,
            run: $run,
            shortcut: $shortcut,
            tab: TabKind::FOLDERS,
            enabled: function (Workspace $workspace) use ($enabled): bool {
                $folders = $workspace->folders();

                return ! is_null($folders->tree) && (is_null($enabled) || $enabled($folders));
            },
            beginsSection: $beginsSection,
            replaces: $replaces,
        );
    }

    /**
     * Act on the comparison in the active tab, and say that it changed.
     *
     * @param  Closure(FolderComparison): mixed  $act
     * @return Closure(Workspace): void
     */
    private static function touching(Closure $act): Closure
    {
        return function (Workspace $workspace) use ($act): void {
            $workspace->folders()->notify(null);
            $act($workspace->folders());
            $workspace->touch($workspace->active);
        };
    }

    /**
     * Change the display filter, or when folders are shown.
     */
    private static function show(Workspace $workspace, DisplayFilter|FolderDisplay ...$changes): void
    {
        new FolderBrowser($workspace, $workspace->active)->filter(...$changes);
    }

    private static function ignoreUnimportant(Workspace $workspace): void
    {
        $folders = $workspace->folders();
        $settings = $folders->session->settings;
        $comparison = $settings->comparison->with(ignoreUnimportant: ! $settings->comparison->ignoreUnimportant);

        $folders->notify(null);

        if (! is_null($folders->tree)) {
            $folders->tree->applySettings($comparison);
            $folders->rowsHidden();
        }

        $workspace->changeSession($workspace->active, $folders->session->with($settings->with(comparison: $comparison)));
    }

    private static function swap(Workspace $workspace): void
    {
        $workspace->changeSession($workspace->active, $workspace->folders()->session->swapped());
    }

    /**
     * Do what a double-click does: open or close a folder, and open files as text.
     */
    private static function open(Workspace $workspace): void
    {
        $tab = $workspace->active;
        $tab->content->notify(null);
        $opened = self::openable($tab->content);

        match (true) {
            $opened instanceof Session => $workspace->start($workspace->textSession($opened->left, $opened->right)),
            $opened->isFolder() => new FolderBrowser($workspace, $tab)->toggle($opened),
            default => $workspace->openRow($tab, $opened),
        };
    }

    /**
     * Whether the selection holds a pair of files, or a folder on both sides that has or may have one, and
     * no file is being written.
     */
    private static function canCompareContents(FolderComparison $folders): bool
    {
        return ! $folders->transfers() && array_any($folders->selection->rows(), fn (Row $row) => $row->hasContentsToCompare()
            || ($row->isFolder() && is_null($row->pair->onlySide()) && (! $row->isRead || $row->children)));
    }

    /**
     * What Open would open: the one selected row, or a comparison of two files selected in different
     * rows. Null when the selection is neither.
     */
    private static function openable(FolderComparison $folders): Row|Session|null
    {
        $rows = $folders->selection->rows();
        $areFiles = array_all($rows, fn (Row $row) => $row->pair->kind() === EntryKind::FILE);

        if (count($rows) === 1) {
            return $areFiles || $rows[0]->isFolder() ? $rows[0] : null;
        }

        if (count($rows) !== 2 || ! $areFiles) {
            return null;
        }

        $files = [];

        foreach ($rows as $row) {
            foreach (Side::cases() as $side) {
                if ($folders->selection->has($row, $side) && ! is_null($path = $folders->tree->path($row, $side))) {
                    $files[] = [$side->value, $folders->tree->positionOf($row), $path];
                }
            }
        }

        // The file on the left side goes left, and of two on one side the upper one.
        sort($files);

        return count($files) === 2 ? Session::text($files[0][2], $files[1][2]) : null;
    }

    /**
     * Go to the next visible row below, or above for -1, that differs. An open folder is passed over for
     * what is in it.
     */
    private static function goToDifference(Workspace $workspace, int $direction): void
    {
        $folders = $workspace->folders();
        $tree = $folders->tree;
        $current = $folders->selection->current();
        $shown = is_null($current) ? null : $folders->nearestShown($current);
        $from = is_null($shown) ? null : $tree->positionOf($shown);
        $rows = $tree->visible(0, $tree->visibleCount());
        $at = is_null($from) ? ($direction > 0 ? 0 : count($rows) - 1) : $from + $direction;

        while (isset($rows[$at]) && ! self::differs($rows[$at])) {
            $at += $direction;
        }

        if (isset($rows[$at])) {
            new FolderBrowser($workspace, $workspace->active)->moveTo($at);
        } else {
            $folders->notify($direction > 0 ? 'There are no more differences below.' : 'There are no more differences above.');
        }

        $workspace->touch($workspace->active);
    }

    private static function differs(Row $row): bool
    {
        return ! ($row->isFolder() && $row->isOpen) && array_any(
            $row->statuses(),
            fn (Status $status) => $status !== Status::UNKNOWN && DisplayFilter::DIFFERENCES->shows($status),
        );
    }
}
