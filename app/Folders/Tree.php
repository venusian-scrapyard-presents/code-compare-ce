<?php

namespace App\Folders;

use InvalidArgumentException;

/**
 * The comparison of two folders: one tree of rows serving both sides.
 *
 * The tree reads nothing itself. It says which folders to read next, takes their listings as they
 * arrive, and keeps every row, folder status and the list of visible rows true as it learns more.
 */
class Tree
{
    /** The pair of base folders. It is always open and is not a visible row. */
    public readonly Row $root;

    private QuickTests $quickTests;

    private readonly ReadQueue $queue;

    private readonly VisibleRows $visibleRows;

    /** @var array<int, Row> Every row in the tree, by id. */
    private array $rows = [];

    /** @var array<int, true> The reads under way, by their number. */
    private array $underWay = [];

    private int $lastRow = 0;

    private int $lastRead = 0;

    /** How many rows have left the tree. Who keeps a list of rows by their ids can tell from it that the list is old. */
    public private(set) int $departures = 0;

    public private(set) Settings $settings;

    public private(set) Filters $filters;

    public private(set) SortOrder $order;

    public function __construct(
        public readonly string $leftPath,
        public readonly string $rightPath,
        ?Settings $settings = null,
        ?Filters $filters = null,
        ?SortOrder $order = null,
    ) {
        $this->settings = $settings ?? new Settings;
        $this->filters = $filters ?? new Filters;
        $this->order = $order ?? new SortOrder;
        $this->quickTests = new QuickTests($this->settings);
        $this->queue = new ReadQueue;

        $this->root = new Row($this->lastRow, null, new Pair(
            new Entry('', EntryKind::FOLDER),
            new Entry('', EntryKind::FOLDER),
        ));
        $this->root->isScanned = $this->settings->scanInBackground;
        $this->root->isOpen = true;
        $this->judgeRoot();
        $this->rows[$this->root->id] = $this->root;
        $this->visibleRows = new VisibleRows($this->root, $this->filters);
        $this->queue->ask($this->root);
    }

    /**
     * The row with an id, or null once it has left the tree.
     */
    public function row(int $id): ?Row
    {
        return $this->rows[$id] ?? null;
    }

    /**
     * The full path of a row, or null on a side where it does not exist. Nothing exists on a side that has
     * no base folder yet.
     */
    public function path(Row $row, Side $side): ?string
    {
        $path = $row->relativePath($side);

        if (is_null($path) || $this->base($side) === '') {
            return null;
        }

        return $path === '' ? $this->base($side) : rtrim($this->base($side), '/').'/'.$path;
    }

    /**
     * The path of a side's base folder. Empty while that side has none: the other side is then compared
     * with nothing, and everything in it is only there.
     */
    public function base(Side $side): string
    {
        return $side === Side::LEFT ? $this->leftPath : $this->rightPath;
    }

    /**
     * The full path of a row, or on a side where it does not exist the one it would have there. Null when
     * the folder it would be in does not exist there either.
     */
    public function placeOf(Row $row, Side $side): ?string
    {
        $folder = is_null($row->parent) ? null : $this->path($row->parent, $side);

        return $this->path($row, $side)
            ?? (is_null($folder) ? null : rtrim($folder, '/').'/'.$row->name($side));
    }

    /**
     * The folders to read now, as many as keep a number of them being read at once.
     *
     * @return list<FolderRead>
     */
    public function nextReads(int $atOnce = 4): array
    {
        $reads = [];

        while (count($this->underWay) < $atOnce && ! is_null($row = $this->queue->next())) {
            $row->reading = ++$this->lastRead;
            $row->arrived = [];
            $this->underWay[$row->reading] = true;

            $reads[] = new FolderRead(
                $row->reading,
                $row->id,
                $this->path($row, Side::LEFT),
                $this->path($row, Side::RIGHT),
            );
        }

        return $reads;
    }

    /**
     * Take one side's listing of a folder. Its rows appear when every side has arrived, which the
     * return value tells. A listing nobody waits for any more is ignored.
     */
    public function arrive(FolderRead $read, Side $side, Listing $listing): bool
    {
        $row = $this->row($read->row);

        if ($row?->reading !== $read->id) {
            return false;
        }

        $row->arrived[$side->value] = $listing;

        foreach (Side::cases() as $expected) {
            if (! is_null($read->path($expected)) && ! isset($row->arrived[$expected->value])) {
                return false;
            }
        }

        $left = $row->arrived[Side::LEFT->value] ?? null;
        $right = $row->arrived[Side::RIGHT->value] ?? null;
        $this->endRead($row);
        $this->fill($row, $left, $right);

        return true;
    }

    /**
     * Whether any folder is being read or waiting to be.
     */
    public function isReading(): bool
    {
        return $this->underWay || ! $this->queue->isEmpty();
    }

    /**
     * Abandon all reading. The rows already here stay, and a folder is read again when it is opened.
     */
    public function stop(): void
    {
        $this->queue->clear();

        foreach ($this->rows as $row) {
            $this->endRead($row);
            $row->isScanned = false;
            $row->opensWhenRead = false;
            $row->opensBeneath = false;
        }
    }

    /**
     * Read folders and everything beneath them, without opening them.
     *
     * @param  iterable<Row>  $rows
     */
    public function read(iterable $rows): void
    {
        foreach ($rows as $row) {
            if (! $row->isFolder()) {
                continue;
            }

            $row->isScanned = true;

            if (! $row->isRead) {
                $this->ask($row);
            }

            $this->read(array_filter($row->children, fn (Row $child) => ! $child->isExcluded()));
        }
    }

    /**
     * Read again every folder that was read, open or closed, or the given rows with every folder read
     * beneath them. A closed folder shows what is in it by its colour, so it is as stale as an open one. A
     * file is read again with the folder that holds it. The rows stay until the new listings arrive.
     *
     * @param  iterable<Row>|null  $rows
     */
    public function refresh(?iterable $rows = null): void
    {
        if (is_null($rows)) {
            $this->refreshFolder($this->root, fn (Row $row) => $row->isRead);

            return;
        }

        foreach ($rows as $row) {
            if ($row->isFolder()) {
                $this->refreshFolder($row, fn (Row $row) => $row->isRead);
            } else {
                $this->ask($row->parent);
            }
        }
    }

    /**
     * Read the given folders again, and nothing beneath them. The rows stay until the new listings arrive.
     *
     * @param  iterable<Row>  $folders
     */
    public function readAgain(iterable $folders): void
    {
        foreach ($folders as $folder) {
            $this->ask($folder);
        }
    }

    /**
     * Open a folder. One that has not been read is read first, and opens when its rows arrive.
     */
    public function open(Row $row): void
    {
        if (! $row->isFolder()) {
            return;
        }

        if (! $row->isRead) {
            $row->opensWhenRead = true;
            $this->ask($row);

            return;
        }

        $row->isOpen = true;
        $this->visibleRows->forget();
    }

    /**
     * Close a folder. The base folders stay open.
     */
    public function close(Row $row): void
    {
        $row->isOpen = $row === $this->root;
        $row->opensWhenRead = false;
        $row->opensBeneath = false;
        $this->visibleRows->forget();
    }

    public function toggle(Row $row): void
    {
        $row->isOpen || $row->opensWhenRead ? $this->close($row) : $this->open($row);
    }

    /**
     * Open a folder and every folder beneath it, including those still to be read.
     */
    public function openBeneath(Row $row): void
    {
        if (! $row->isFolder() || $row->isExcluded()) {
            return;
        }

        $row->opensBeneath = ! $row->isRead;
        $this->open($row);

        foreach ($row->children as $child) {
            $this->openBeneath($child);
        }
    }

    /**
     * Close a folder and every folder beneath it.
     */
    public function closeBeneath(Row $row): void
    {
        $this->close($row);

        foreach ($row->children as $child) {
            if ($child->isFolder()) {
                $this->closeBeneath($child);
            }
        }
    }

    public function openAll(): void
    {
        $this->openBeneath($this->root);
    }

    public function closeAll(): void
    {
        $this->closeBeneath($this->root);
    }

    public function visibleCount(): int
    {
        return $this->visibleRows->count();
    }

    /**
     * The visible rows from an index on.
     *
     * @return list<Row>
     */
    public function visible(int $from, int $count): array
    {
        return $this->visibleRows->range($from, $count);
    }

    /**
     * The index of a row among the visible ones, or null when it is not visible.
     */
    public function positionOf(Row $row): ?int
    {
        return $this->visibleRows->positionOf($row);
    }

    /**
     * Whether the filters show a row, whether or not the folders above it are open.
     */
    public function shows(Row $row): bool
    {
        return $row->isShownBy($this->filters);
    }

    public function sort(SortOrder $order): void
    {
        $this->order = $order;

        foreach ($this->rows as $row) {
            if ($row->children) {
                $row->children = $order->sort($row->children);
            }
        }

        $this->visibleRows->forget();
    }

    /**
     * Change the filters. Folders the name filter now lets in are read.
     */
    public function applyFilters(Filters $filters): void
    {
        $namesChanged = (string) $filters->names !== (string) $this->filters->names;
        $this->filters = $filters;
        $this->visibleRows->filter($filters);

        if ($namesChanged) {
            $this->judgeRoot();
            $this->queue->clearBackground();
            $this->judgeBeneath($this->root);
            $this->addUpBeneath($this->root);
        }
    }

    /**
     * Change the rules that decide a status, and decide every status again from what is known.
     *
     * @throws InvalidArgumentException When a changed setting would have given other rows.
     */
    public function applySettings(Settings $settings): void
    {
        if (! $settings->readsAndPairsLike($this->settings)) {
            throw new InvalidArgumentException('A setting that decides what is read or paired needs a new comparison.');
        }

        $this->settings = $settings;
        $this->quickTests = new QuickTests($settings);
        $this->addUpBeneath($this->root);
        $this->visibleRows->forget();
    }

    /**
     * Have rows, with all that is beneath them, count as the same, or as what they are again. A row keeps this for
     * as long as it is in the tree.
     *
     * @param  iterable<Row>  $rows
     */
    public function ignore(iterable $rows, bool $isIgnored): void
    {
        foreach ($rows as $row) {
            $row->isMarkedIgnored = $isIgnored;
        }

        $this->addUpBeneath($this->root);
        $this->visibleRows->forget();
    }

    /**
     * The row at a path beneath the base folder of a side, as far as its folders are read.
     */
    public function at(string $path, Side $side): ?Row
    {
        $row = $this->root;

        foreach (explode('/', $path) as $name) {
            $row = array_find($row->children, fn (Row $child) => $child->entry($side)?->name === $name);

            if (is_null($row)) {
                return null;
            }
        }

        return $row;
    }

    /**
     * Put the result of comparing contents on a row, and tell whether it was taken. It is not when the
     * row has gone, has no two files, or no longer holds the pair that was compared.
     *
     * @param  Pair|null  $compared  The row's pair at the time the comparison was started.
     */
    public function record(Row $row, ContentResult $result, ?Pair $compared = null): bool
    {
        if ($this->row($row->id) !== $row
            || ! $row->hasContentsToCompare()
            || (! is_null($compared) && $compared !== $row->pair)) {
            return false;
        }

        $before = $row->contribution();
        $row->contentResult = $result;
        $row->status = $this->statusOf($row);
        $this->updateAbove($row, $before);

        if ($this->filters->canHide()) {
            $this->visibleRows->forget();
        }

        return true;
    }

    /**
     * Read a folder before the background scan, unless it is being read already or has left the tree.
     */
    private function ask(Row $row): void
    {
        if (! $row->isBeingRead() && $this->row($row->id) === $row) {
            $this->queue->ask($row);
        }
    }

    private function endRead(Row $row): void
    {
        if ($row->isBeingRead()) {
            unset($this->underWay[$row->reading]);
            $row->reading = null;
            $row->arrived = [];
        }
    }

    /**
     * @param  callable(Row): bool  $includes  Which folders beneath are read again too.
     */
    private function refreshFolder(Row $folder, callable $includes): void
    {
        $this->ask($folder);

        foreach ($folder->children as $row) {
            if ($row->isFolder() && ! $row->isExcluded() && $includes($row)) {
                $this->refreshFolder($row, $includes);
            }
        }
    }

    /**
     * Give a folder the rows of a new pair of listings, keeping the rows it already had.
     *
     * When one side could not be read nothing is said of the other, because what is missing from an
     * unread folder is not known to be missing.
     */
    private function fill(Row $folder, ?Listing $left, ?Listing $right): void
    {
        $before = $folder->contribution();
        $wasShown = $this->shows($folder);
        $folder->isRead = true;
        $folder->readErrors = [$left?->error, $right?->error];
        $folder->namesAreCaseSensitive = Listing::tellCaseApart($left, $right);

        $pairs = $folder->hasError() ? [] : (new Pairing($this->settings))->pair($left, $right);
        $folder->children = $this->order->sort($this->match($folder, $pairs));

        $this->judgeChildren($folder);
        $this->addUp($folder);
        $this->updateAbove($folder, $before);

        if ($folder->opensWhenRead) {
            $folder->isOpen = true;
            $folder->opensWhenRead = false;
        }

        foreach ($folder->children as $row) {
            if ($folder->opensBeneath) {
                $this->openBeneath($row);
            }

            $this->queueUnread($row);
        }

        $folder->opensBeneath = false;

        if ($folder->isOpen || $this->filters->canHide() || $wasShown !== $this->shows($folder)) {
            $this->visibleRows->forget();
        }
    }

    /**
     * Turn pairs into rows: the row that had the same entry before, or a new one. Rows left without a
     * pair leave the tree.
     *
     * @param  list<Pair>  $pairs
     * @return list<Row>
     */
    private function match(Row $folder, array $pairs): array
    {
        $known = [[], []];

        foreach ($folder->children as $row) {
            foreach (Side::cases() as $side) {
                if (! is_null($entry = $row->entry($side))) {
                    $known[$side->value][$entry->name] = $row;
                }
            }
        }

        $rows = [];

        foreach ($pairs as $pair) {
            $row = $this->findKnown($known, $pair, $rows);

            if (is_null($row)) {
                $row = new Row(++$this->lastRow, $folder, $pair);
                $this->rows[$row->id] = $row;
                $this->beginFolder($row);
            } elseif (! $row->pair->equals($pair)) {
                $this->changePair($row, $pair);
            }

            $rows[$row->id] = $row;
        }

        foreach ($folder->children as $row) {
            if (! isset($rows[$row->id])) {
                $this->drop($row);
            }
        }

        return array_values($rows);
    }

    /**
     * @param  array{array<string, Row>, array<string, Row>}  $known  Earlier rows by name, for each side.
     * @param  array<int, Row>  $taken  Rows that already have a new pair.
     */
    private function findKnown(array $known, Pair $pair, array $taken): ?Row
    {
        foreach (Side::cases() as $side) {
            $entry = $pair->entry($side);
            $row = is_null($entry) ? null : $known[$side->value][$entry->name] ?? null;

            if (! is_null($row) && ! isset($taken[$row->id]) && $row->pair->kind() === $pair->kind()) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Give a row a pair that has changed. A result found for the old pair no longer holds, and a
     * folder that appeared or vanished on a side has to be read again.
     */
    private function changePair(Row $row, Pair $pair): void
    {
        $old = $row->pair;
        $row->pair = $pair;
        $row->contentResult = ContentResult::NOT_COMPARED;

        $isSameFolder = $old->onlySide() === $pair->onlySide()
            && $old->left?->error === $pair->left?->error
            && $old->right?->error === $pair->right?->error;

        if (! $row->isFolder() || $isSameFolder) {
            return;
        }

        $this->endRead($row);
        $this->queue->remove($row);

        foreach ($row->children as $child) {
            $this->drop($child);
        }

        $row->children = [];
        $row->beneath = new Totals;
        $row->readErrors = [];
        $row->opensWhenRead = $row->opensWhenRead || $row->isOpen;
        $row->isOpen = false;
        $this->beginFolder($row);
    }

    /**
     * Set a folder's first state. One that is known to be impossible to enter counts as read.
     */
    private function beginFolder(Row $row): void
    {
        $row->isRead = $row->isFolder() && $row->hasError();
    }

    /**
     * Take a row and everything beneath it out of the tree.
     */
    private function drop(Row $row): void
    {
        $this->endRead($row);
        $this->queue->remove($row);
        unset($this->rows[$row->id]);
        $this->departures++;

        foreach ($row->children as $child) {
            $this->drop($child);
        }
    }

    private function judgeRoot(): void
    {
        $verdict = $this->filters->names->ofBase();
        $this->root->verdicts = [$verdict, $verdict];
    }

    /**
     * Ask the name filter again about every row beneath a folder, and queue the folders it lets in.
     */
    private function judgeBeneath(Row $folder): void
    {
        $this->judgeChildren($folder);

        foreach ($folder->children as $row) {
            if ($row->isFolder()) {
                $this->judgeBeneath($row);
                $this->queueUnread($row);
            }
        }
    }

    /**
     * Ask the name filter about each side of a folder's rows.
     */
    private function judgeChildren(Row $folder): void
    {
        $names = $this->filters->names;
        $paths = [];

        foreach (Side::cases() as $side) {
            $path = $folder->relativePath($side);
            $paths[$side->value] = $path === '' || is_null($path) ? '' : $path.'/';
        }

        foreach ($folder->children as $row) {
            foreach (Side::cases() as $side) {
                $at = $side->value;
                $entry = $row->entry($side);
                $row->verdicts[$at] = match (true) {
                    is_null($entry) => null,
                    $row->isFolder() => $names->ofFolder($paths[$at].$entry->name, $folder->verdicts[$at], $folder->namesAreCaseSensitive),
                    default => $names->ofFile($paths[$at].$entry->name, $folder->verdicts[$at], $folder->namesAreCaseSensitive),
                };
            }

            if ($row->isFolder()) {
                $row->isScanned = $row->isScanned || $this->isScannedIn($folder, $row);
            }
        }
    }

    /**
     * Decide the status of every row beneath a folder again, and add them up from the bottom.
     */
    private function addUpBeneath(Row $folder): void
    {
        foreach ($folder->children as $row) {
            if ($row->isFolder()) {
                $this->addUpBeneath($row);
            }
        }

        $this->addUp($folder);
    }

    /**
     * Decide the status of a folder's own rows, and add up what they contribute.
     */
    private function addUp(Row $folder): void
    {
        $folder->beneath = new Totals;

        foreach ($folder->children as $row) {
            if (! $row->isFolder()) {
                $row->status = $this->statusOf($row);
            }

            $folder->beneath->add($row->contribution());
        }
    }

    /**
     * Whether a folder is read in the background along with the one that holds it. A top-level folder on
     * one side only is not, since its status is known without reading it, unless the name filter needs
     * its contents to know whether it belongs.
     */
    private function isScannedIn(Row $folder, Row $row): bool
    {
        return $folder->isScanned && (
            $row->level > 0
            || $this->settings->scanTopLevelOrphans
            || is_null($row->pair->onlySide())
            || $row->dependsOnContents()
        );
    }

    /**
     * Queue a folder that still has to be read, if it was opened or belongs to the background scan.
     */
    private function queueUnread(Row $row): void
    {
        if (! $row->isFolder() || $row->isRead || $row->isBeingRead() || $row->isExcluded()) {
            return;
        }

        if ($row->opensWhenRead) {
            $this->queue->ask($row);
        } elseif ($row->isScanned) {
            $this->queue->scan($row);
        }
    }

    private function statusOf(Row $row): Status
    {
        return match (true) {
            $row->isExcluded() => Status::NONE,
            $row->isIgnored() => Status::SAME,
            default => Status::ofPair($row->pair, $row->contentResult, $this->quickTests),
        };
    }

    /**
     * Carry a change in one row up through the folders that hold it.
     *
     * @param  Totals  $before  What the row added to its folder before the change.
     */
    private function updateAbove(Row $row, Totals $before): void
    {
        while (! is_null($folder = $row->parent)) {
            $after = $row->contribution();

            if ($after == $before) {
                return;
            }

            $folderBefore = $folder->contribution();
            $folder->beneath->replace($before, $after);
            $row = $folder;
            $before = $folderBefore;
        }
    }
}
