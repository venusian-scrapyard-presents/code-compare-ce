@template
{{-- The dialog that says what deleting the selection would take away, and asks whether to do it. It opens at
     once, and can be agreed to when all is counted. --}}
<Column name="delete-files" spacing="10" padding="20" minSize="460 0">
    <Label name="title" fill="horizontal" font="13 bold">Delete</Label>
    @foreach ($this->counter->offered as $side)
    <Column :key="$side->name" :name="$side->word()" fill="horizontal" spacing="2">
        <Checkbox name="chosen" :checked="$this->isChosen($side)" @change="fn (bool $chosen) => $this->choose($side, $chosen)">{{ ucfirst($side->word()) }} side: {{ $this->amount($side) }}</Checkbox>
        <Label name="folder" fill="horizontal" font="12" wrap margin="0 0 0 20" :color="$this->color('message')">{{ $this->folder($side) }}</Label>
    </Column>
    @endforeach
    @if ($hasTrash)
    <Checkbox key="trash" name="to-trash" :checked="$toTrash" @change="useTrash">Move to the Trash</Checkbox>
    @endif
    @if (! $toTrash)
    <Label key="for-good" name="for-good" fill="horizontal" font="13 bold" wrap :color="$this->color('result-failed')">What is deleted cannot be brought back.</Label>
    @endif
    @if ($this->counter->count->hasHidden)
    <Column key="filters" name="filters" fill="horizontal" spacing="6">
        <Label font="13 bold">Filters:</Label>
        <Label name="hidden" fill="horizontal" font="13" wrap>Selected folder(s) contain items hidden by display or file filters. A folder that keeps hidden items is not deleted.</Label>
        <Checkbox name="include-hidden" :checked="$includeHidden" @change="includeHiddenItems">Include hidden items in operation</Checkbox>
    </Column>
    @endif
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" :role="$this->roles()['cancel']" @click="cancel">Cancel</Button>
        <Button name="start" :role="$this->roles()['start']" :enabled="$this->canStart()" @click="start">{{ $toTrash ? 'Move to Trash' : 'Delete' }}</Button>
    </Row>
</Column>
@endtemplate

@script
use WeakReference;
use App\Drawing\Format;
use App\Drawing\Palette;
use App\Folders\Side;
use App\Workspace\DeletionCounter;
use Surface\Contracts\Toolkits\UI\ButtonRole;

/** Makes the plan while the dialog is open. */
public ?DeletionCounter $counter = null;

/** Whether the system has a trash to offer here. */
public bool $hasTrash = false;

/** Whether what is deleted goes there. */
public bool $toTrash = false;

public bool $includeHidden = false;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        $view = WeakReference::create($this);
        $this->counter->onChange(static fn () => $view->get()?->refresh());
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

/**
 * What each button is for. Return moves to the trash, from which a file can be brought back. It does not
 * delete for good: there it presses Cancel, as Escape does.
 *
 * @return array{cancel: ButtonRole, start: ButtonRole}
 */
public function roles(): array
{
    return $this->toTrash
        ? ['cancel' => ButtonRole::CANCEL, 'start' => ButtonRole::DEFAULT]
        : ['cancel' => ButtonRole::DEFAULT_CANCEL, 'start' => ButtonRole::NORMAL];
}

public function isChosen(Side $side): bool
{
    return in_array($side, $this->counter->sides, true);
}

public function choose(Side $side, bool $isChosen): void
{
    $this->counter->choose($side, $isChosen);
    $this->refresh();
}

public function folder(Side $side): string
{
    return $this->counter->count->tree->base($side);
}

/** The files, the folders and the bytes that would go on a side. */
public function amount(Side $side): string
{
    if (! $this->isChosen($side)) {
        return 'nothing is deleted here';
    }

    if ($this->counter->isCounting()) {
        return 'counting…';
    }

    $format = app(Format::class);
    $plan = $this->counter->count;

    return implode(', ', [$format->files($plan->files($side)), $format->folders($plan->folders($side)), $format->amount($plan->bytes($side))]);
}

public function canStart(): bool
{
    return $this->counter->plan()?->isEmpty() === false;
}

public function useTrash(bool $toTrash): void
{
    $this->toTrash = $toTrash;
    $this->refresh();
}

public function includeHiddenItems(bool $include): void
{
    $this->includeHidden = $include;
    $this->counter->includeHidden($include);
}

public function start(): void
{
    if ($this->canStart()) {
        $this->answerDialog([$this->counter->plan(), $this->toTrash]);
    }
}

public function cancel(): void
{
    $this->cancelDialog();
}

public function color(string $name): string
{
    return config("colors.{$name}");
}
@endscript
