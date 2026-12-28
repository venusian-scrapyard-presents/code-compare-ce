@template
<Column fill>
    @if ($this->active()->kind() === TabKind::FOLDERS)
    <FolderView :key="$this->active()->id" :tab="$this->active()" />
    @elseif ($this->active()->kind() === TabKind::TEXT)
    <Column :key="'text-'.$this->active()->id" fill padding="24" spacing="8">
        <Label font="15 bold">Opened as text: {{ $this->active()->title() }}</Label>
        <Label name="opened-left" font="13">Left: {{ $this->active()->content->session->left ?: 'nothing on this side' }}</Label>
        <Label name="opened-right" font="13">Right: {{ $this->active()->content->session->right ?: 'nothing on this side' }}</Label>
        <Button name="back" @click="back">Close the tab</Button>
    </Column>
    @else
    <Column key="home" fill padding="24" spacing="8">
        <Label font="15 bold">The folder comparison was closed.</Label>
    </Column>
    @endif
</Column>
@endtemplate

@script
use WeakReference;
use App\Commands\Registry;
use App\Workspace\Tab as WorkspaceTab;
use App\Workspace\TabKind;
use App\Workspace\Workspace;

public function mounted(): void
{
    parent::mounted();

    // The view follows the workspace to whichever tab is active.
    $view = WeakReference::create($this);
    $shown = $this->active();
    app(Workspace::class)->onChange(static function () use ($view, &$shown): void {
        $active = app(Workspace::class)->active;

        if ($shown !== $active || $shown->content !== $active->content) {
            $shown = $active;
            app('event-loop')->at(0.0, static fn () => $view->get()?->refresh());
        }
    });
}

public function active(): WorkspaceTab
{
    return app(Workspace::class)->active;
}

public function back(): void
{
    app(Registry::class)->run('tabs.close');
}
@endscript
