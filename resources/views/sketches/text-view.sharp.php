@template
<Column fill>
    @if ($this->active()->kind() === TabKind::TEXT)
    <TextView :key="$this->active()->id" :tab="$this->active()" />
    @else
    <Column key="home" fill padding="24" spacing="8">
        <Label font="15 bold">The text comparison was closed.</Label>
    </Column>
    @endif
</Column>
@endtemplate

@script
use WeakReference;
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
@endscript
