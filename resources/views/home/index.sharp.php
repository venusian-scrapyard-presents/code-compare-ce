@template
{{-- The workspace: its tabs, each with what it shows. The view keeps nothing of its own: the pointer changes
     the workspace, and every change to the workspace renders it. --}}
<TabView name="tabs" fill minSize="600 300" :selected="$this->place()" @change="chosen" @close="close" @reorder="reorder">
    @foreach ($this->tabs() as $tab)
    <Tab :key="$tab->id" :name="'tab-'.$tab->id" :title="$tab->title()" :changed="$tab->isChanged()" :closable="$this->isClosable($tab)">
        @if ($tab->kind() === TabKind::HOME)
        <HomeView key="home" :tab="$tab" />
        @elseif ($tab->kind() === TabKind::FOLDERS)
        <FolderView key="folders" :tab="$tab" />
        @else
        <TextView key="text" :tab="$tab" />
        @endif
    </Tab>
    @endforeach
</TabView>
@endtemplate

@script
use WeakReference;
use App\Commands\Registry;
use App\Drawing\Palette;
use App\Workspace\Change;
use App\Workspace\Tab as WorkspaceTab;
use App\Workspace\TabKind;
use App\Workspace\Workspace;

/** @var list<array{int, string, bool, bool}> The tabs as they were last rendered. */
private array $strip = [];

public function mounted(): void
{
    parent::mounted();
    $view = WeakReference::create($this);
    app(Workspace::class)->onChange(static fn (Change $change, WorkspaceTab $tab) => $view->get()?->heard($change, $tab));
    Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
}

/** @return list<WorkspaceTab> */
public function tabs(): array
{
    $this->strip = $this->strip();

    return app(Workspace::class)->tabs;
}

public function place(): int
{
    return (int) array_search(app(Workspace::class)->active, app(Workspace::class)->tabs, true);
}

public function isClosable(WorkspaceTab $tab): bool
{
    return app(Registry::class)->isEnabled('tabs.close', $tab);
}

public function chosen(int $index, int $id): void
{
    if (! is_null($tab = app(Workspace::class)->tab($id))) {
        app(Workspace::class)->activate($tab);
    }
}

/** The close control does what Close Tab in the menu does, to its own tab. */
public function close(int $id): void
{
    if (! is_null($tab = app(Workspace::class)->tab($id))) {
        app(Registry::class)->run('tabs.close', $tab);
    }
}

/** @param list<int> $ids */
public function reorder(array $ids): void
{
    app(Workspace::class)->reorder($ids);
}

/**
 * A comparison renders itself when something about it changed, which while it is read is many times a second.
 * This view does so for that only when the strip or a home is to look different.
 */
private function heard(Change $change, WorkspaceTab $tab): void
{
    if ($change !== Change::UPDATED || $tab->kind() === TabKind::HOME || $this->strip !== $this->strip()) {
        $this->refresh();
    }
}

/** @return list<array{int, string, bool, bool}> */
private function strip(): array
{
    return array_map(
        fn (WorkspaceTab $tab) => [$tab->id, $tab->title(), $tab->isChanged(), $this->isClosable($tab)],
        app(Workspace::class)->tabs,
    );
}
@endscript
