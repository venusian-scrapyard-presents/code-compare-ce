<?php

namespace App\Workspace;

use App\Folders\EntryKind;
use App\Folders\Row;
use App\Folders\Side;
use App\Folders\Tree;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Sessions\SessionKind;
use App\Sessions\Sessions;
use App\Sessions\TextSettings;
use App\Text\Recovery\LostComparison;
use App\Text\Side as TextSide;
use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * The open tabs, which one is active, and so what a command acts on. There is always at least one tab.
 *
 * Every change goes through here. It is stored where it must be, and then announced.
 */
class Workspace
{
    /** @var list<Tab> In the order they are shown. */
    public private(set) array $tabs = [];

    public private(set) Tab $active;

    private int $lastTab = 0;

    /** @var array<int, Closure(Change, Tab): void> */
    private array $listeners = [];

    private int $lastListener = 0;

    /** @var list<Session>|null What recent() answers, or null when it has to be read again. */
    private ?array $recent = null;

    public function __construct(
        private readonly Sessions $sessions,
        private readonly AppSettings $settings,
    ) {
        $this->add(new Home);
    }

    /**
     * Hear of every change, after it was made.
     *
     * @param  Closure(Change, Tab): void  $listener
     * @return Closure(): void Stops it.
     */
    public function onChange(Closure $listener): Closure
    {
        $id = ++$this->lastListener;
        $this->listeners[$id] = $listener;

        return function () use ($id): void {
            unset($this->listeners[$id]);
        };
    }

    /**
     * The folder comparison in the active tab. A command that belongs to such a tab asks for it here, and so
     * says what it acts on.
     */
    public function folders(): FolderComparison
    {
        return $this->active->content instanceof FolderComparison
            ? $this->active->content
            : throw new LogicException('The active tab holds no folder comparison.');
    }

    /**
     * The text comparison in the active tab.
     */
    public function text(): TextComparison
    {
        return $this->active->content instanceof TextComparison
            ? $this->active->content
            : throw new LogicException('The active tab holds no text comparison.');
    }

    /**
     * Home in the active tab.
     */
    public function homePage(): Home
    {
        return $this->active->content instanceof Home
            ? $this->active->content
            : throw new LogicException('The active tab does not show home.');
    }

    public function tab(int $id): ?Tab
    {
        return array_find($this->tabs, fn (Tab $tab) => $tab->id === $id);
    }

    /**
     * The remembered comparisons, the last used first. They are read once for each change to them,
     * so a view may ask on every render.
     *
     * @return list<Session>
     */
    public function recent(): array
    {
        return $this->recent ??= $this->sessions->all();
    }

    /**
     * Take a session off the remembered ones. A tab that shows it stays open.
     */
    public function forget(Session $session): void
    {
        $this->settle(Change::UPDATED, $this->active, fn () => $this->sessions->forget($session));
    }

    /**
     * Put the tabs in another order. A tab that is not named comes after those that are.
     *
     * @param  list<int>  $ids
     */
    public function reorder(array $ids): void
    {
        $places = array_flip($ids);
        $tabs = $this->tabs;
        usort($tabs, fn (Tab $one, Tab $other) => ($places[$one->id] ?? PHP_INT_MAX) <=> ($places[$other->id] ?? PHP_INT_MAX));

        if ($tabs !== $this->tabs) {
            $this->tabs = $tabs;
            $this->announce(Change::REORDERED, $this->active);
        }
    }

    /**
     * Open home in a new tab.
     */
    public function newTab(): Tab
    {
        $tab = $this->add(new Home);
        $this->announce(Change::OPENED, $tab);

        return $tab;
    }

    /**
     * Open a session: in the active tab when that shows home, and otherwise in a new one.
     */
    public function start(Session $session): Tab
    {
        return $this->place($this->comparison($session->opened()));
    }

    /**
     * A comparison of two files by the rules new ones begin with.
     */
    public function textSession(string $left, string $right): Session
    {
        return Session::text($left, $right, new TextSettings($this->settings->textRules()));
    }

    /**
     * Open a comparison with its recovered text, where a session opens, or in the tab that shows the same
     * files. What that tab holds is let go of, so it must have nothing unsaved.
     */
    public function recover(LostComparison $lost): Tab
    {
        $open = $this->tabWith($lost->path(TextSide::LEFT), $lost->path(TextSide::RIGHT));

        if (is_null($open)) {
            return $this->place(new TextComparison($this->textSession($lost->path(TextSide::LEFT), $lost->path(TextSide::RIGHT))->opened(), lost: $lost));
        }

        $open->show(new TextComparison($open->content->session, $open->content->origin, lost: $lost));
        $this->announce(Change::REPLACED, $open);
        $this->activate($open);

        return $open;
    }

    /**
     * The tab that compares two files as text, wherever it was opened from.
     */
    public function tabWith(string $left, string $right): ?Tab
    {
        $files = Session::text($left, $right);

        return array_find($this->tabs, fn (Tab $tab) => $tab->content instanceof TextComparison && $files->comparesLike($tab->content->session));
    }

    /**
     * Show a comparison in the active tab when that shows home, and otherwise in a new one.
     */
    private function place(Comparison $content): Tab
    {
        $replaces = $this->active->kind() === TabKind::HOME;

        if ($replaces) {
            $tab = $this->active;
            $tab->show($content);
        } else {
            $tab = $this->add($content);
        }

        $this->settle($replaces ? Change::REPLACED : Change::OPENED, $tab, fn () => $this->recordStart($content));

        return $tab;
    }

    /**
     * Open the file of a row as text in a new tab, or go to the tab that has it open. Where the row has a
     * file on one side only, the other side is a new file at its place, which saving makes.
     */
    public function openRow(Tab $folders, Row $row): Tab
    {
        $tree = $folders->content instanceof FolderComparison ? $folders->content->tree : null;

        if ($tree?->row($row->id) !== $row || $row->pair->kind() === EntryKind::FOLDER) {
            throw new InvalidArgumentException('Only a file of the folder comparison in that tab can be opened from it.');
        }

        if (! is_null($open = array_find($this->tabs, fn (Tab $tab) => $this->rowOf($tab) === $row))) {
            $this->activate($open);

            return $open;
        }

        $files = $this->filesOf($tree, $row);
        $open = $this->tabWith($files->left, $files->right) ?? $this->tabWith($files->right, $files->left);

        // The same files in two tabs would write over each other. A tab that came from elsewhere, or whose row is
        // gone since the folders were swapped, is the row's now.
        if (! is_null($open) && is_null($this->rowOf($open))) {
            $open->content->belongTo(new Origin($folders, $row));
            $this->activate($open);

            return $open;
        }

        $new = array_filter(TextSide::cases(), fn (TextSide $side) => is_null($tree->path($row, $side === TextSide::LEFT ? Side::LEFT : Side::RIGHT)));
        $tab = $this->add(new TextComparison($files->opened(),new Origin($folders, $row), array_values($new)));
        $this->announce(Change::OPENED, $tab);

        return $tab;
    }

    /**
     * The open folder comparison a tab was opened from.
     */
    public function folderTabOf(Tab $tab): ?Tab
    {
        $from = $tab->content instanceof TextComparison ? $tab->content->origin?->tab : null;

        return $from?->content instanceof FolderComparison && in_array($from, $this->tabs, true) ? $from : null;
    }

    /**
     * The row a tab was opened from, as long as it is in an open folder comparison.
     */
    public function rowOf(Tab $tab): ?Row
    {
        $row = is_null($this->folderTabOf($tab)) ? null : $tab->content->origin->row();

        if (is_null($row)) {
            return null;
        }

        // A side that was saved under another name is not the row's file any more.
        $files = $this->filesOf($tab->content->origin->tab->content->tree, $row);

        return $files->comparesLike($tab->content->session) || $files->swapped()->comparesLike($tab->content->session) ? $row : null;
    }

    /**
     * The two files of a row, with the place of one that is not there.
     */
    private function filesOf(Tree $tree, Row $row): Session
    {
        return $this->textSession($tree->placeOf($row, Side::LEFT) ?? '', $tree->placeOf($row, Side::RIGHT) ?? '');
    }

    /**
     * Take in that a side of a text comparison was saved under another path. The texts, the caret and the
     * history stay; only the session names another file.
     */
    public function savedAs(Tab $tab, TextSide $side, string $path): void
    {
        $content = $tab->content;

        if (! $content instanceof TextComparison) {
            throw new InvalidArgumentException('Only a side of a text comparison can be saved under another name.');
        }

        $content->use($content->session->withPath($side === TextSide::LEFT ? Side::LEFT : Side::RIGHT, $path));
        $this->settle(Change::UPDATED, $tab, function () use ($content): void {
            if ($content->isRemembered()) {
                $this->sessions->remember($content->session);
            }
        });
    }

    /**
     * Give a comparison another session. Other settings leave what was loaded in place; another path
     * on either side begins a new comparison in the same tab.
     */
    public function changeSession(Tab $tab, Session $session): void
    {
        $content = $tab->content;

        if (! $content instanceof Comparison || $content->session->kind() !== $session->kind()) {
            throw new InvalidArgumentException('A tab can only take another session of the kind it shows.');
        }

        if ($content->session->comparesLike($session)) {
            $content->use($session);
            $this->settle(Change::UPDATED, $tab, function () use ($content) {
                if ($content->isRemembered()) {
                    $this->sessions->update($content->session);
                }
            });

            return;
        }

        $started = $this->comparison($session->opened());

        if ($content instanceof TextComparison && $started instanceof TextComparison) {
            $started->keepNew($content);
        }

        $tab->show($started);
        $this->settle(Change::REPLACED, $tab, fn () => $this->recordStart($started));
    }

    /**
     * Exchange the two files of a text comparison. They are read again, and a tab that was opened from a row
     * of a folder comparison is still that row's.
     */
    public function swapTexts(Tab $tab): void
    {
        $before = $tab->content;

        if (! $before instanceof TextComparison) {
            throw new InvalidArgumentException('Only a text comparison has two files to exchange.');
        }

        $swapped = new TextComparison($before->session->swapped()->opened());
        $swapped->turnFrom($before);
        $tab->show($swapped);
        $this->settle(Change::REPLACED, $tab, function () use ($swapped): void {
            if ($swapped->isRemembered()) {
                $this->recordStart($swapped);
            }
        });
    }

    /**
     * Say that something a view shows or a command depends on has changed in a tab, such as its
     * selection or what was loaded into it.
     */
    public function touch(Tab $tab): void
    {
        $this->announce(Change::UPDATED, $tab);
    }

    public function activate(Tab $tab): void
    {
        if ($tab === $this->active || ! in_array($tab, $this->tabs, true)) {
            return;
        }

        $this->active = $tab;
        $this->announce(Change::ACTIVATED, $tab);
    }

    /**
     * Go to the tab on the right, and from the last to the first.
     */
    public function next(): void
    {
        $this->activate($this->tabs[($this->position($this->active) + 1) % count($this->tabs)]);
    }

    /**
     * Go to the tab on the left, and from the first to the last.
     */
    public function previous(): void
    {
        $count = count($this->tabs);

        $this->activate($this->tabs[($this->position($this->active) + $count - 1) % $count]);
    }

    /**
     * Show home in the active tab.
     */
    public function home(): void
    {
        $left = $this->active->content;

        if ($left instanceof Home) {
            return;
        }

        $this->active->show(new Home);
        $this->settle(Change::REPLACED, $this->active, fn () => $this->recordEnd($left));
    }

    /**
     * Close a tab. Home opens in place of the last one.
     */
    public function close(Tab $tab): void
    {
        $position = $this->position($tab);

        if (is_null($position)) {
            return;
        }

        $openedFrom = $this->folderTabOf($tab);
        array_splice($this->tabs, $position, 1);

        if (! $this->tabs) {
            $this->add(new Home);
        } elseif ($tab === $this->active) {
            $this->active = $openedFrom ?? $this->tabs[$position] ?? array_last($this->tabs);
        }

        $this->settle(Change::CLOSED, $tab, fn () => $this->recordEnd($tab->content));
    }

    private function add(Content $content): Tab
    {
        return $this->tabs[] = $this->active = new Tab(++$this->lastTab, $content);
    }

    private function position(Tab $tab): ?int
    {
        return array_find_key($this->tabs, fn (Tab $open) => $open === $tab);
    }

    private function comparison(Session $session): Comparison
    {
        return match ($session->kind()) {
            SessionKind::FOLDERS => new FolderComparison($session),
            SessionKind::TEXT => new TextComparison($session),
        };
    }

    private function recordStart(Comparison $content): void
    {
        $session = $content->session;
        $this->sessions->remember($session);

        if ($session->kind() === SessionKind::FOLDERS) {
            $this->settings->rememberFolder($session->right);
            $this->settings->rememberFolder($session->left);
        }
    }

    private function recordEnd(Content $content): void
    {
        if ($content instanceof Comparison && $content->isRemembered()) {
            $this->sessions->remember($content->session);
        }
    }

    /**
     * Store what a change leaves behind, and then announce it. The change is made by now, so it is
     * announced even when storing fails.
     *
     * @param  Closure(): void  $store
     */
    private function settle(Change $change, Tab $tab, Closure $store): void
    {
        $this->recent = null;

        try {
            $store();
        } finally {
            $this->announce($change, $tab);
        }
    }

    private function announce(Change $change, Tab $tab): void
    {
        foreach (array_keys($this->listeners) as $id) {
            if (isset($this->listeners[$id])) {
                ($this->listeners[$id])($change, $tab);
            }
        }
    }
}
