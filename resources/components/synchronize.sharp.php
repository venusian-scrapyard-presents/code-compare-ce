@template
{{-- What making the selected items alike on both sides would copy and delete. --}}
<Column name="synchronize" spacing="10" padding="20" minSize="460 0">
    <Label name="title" fill="horizontal" font="13 bold">{{ $this->form->direction()->title() }}</Label>
    <Label name="explanation" fill="horizontal" font="13" wrap>{{ $this->form->direction()->explanation() }}</Label>
    <Column name="amounts" fill="horizontal" spacing="2">
        @foreach ($this->amounts() as $place => $amount)
        <Label :key="$place" fill="horizontal" font="13 bold" wrap>{{ $amount }}</Label>
        @endforeach
    </Column>
    @if ($this->deletes() && $this->form->hasTrash)
    <Checkbox key="trash" name="to-trash" :checked="$this->form->toTrash" @change="useTrash">Move what is deleted to the Trash</Checkbox>
    @endif
    @if ($this->deletes() && ! $this->form->toTrash)
    <Label key="for-good" name="for-good" fill="horizontal" font="13 bold" wrap :color="$this->color('result-failed')">What is deleted cannot be brought back.</Label>
    @endif
    @if ($this->form->counter->count->hasHidden)
    <Label key="hidden" name="hidden" fill="horizontal" font="12" wrap :color="$this->color('message')">What the filters hide is left alone.</Label>
    @endif
    @if ($this->form->counter->count->unreadable > 0)
    <Label key="unreadable" name="unreadable" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ number_format($this->form->counter->count->unreadable) }} of the folders could not be read, and nothing in them is changed.</Label>
    @endif
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" :role="$this->roles()['cancel']" @click="cancel">Cancel</Button>
        <Button name="start" :role="$this->roles()['start']" :enabled="$this->form->canStart()" @click="start">Synchronize</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Format;
use App\Drawing\Palette;
use App\Workspace\Forms\SyncForm;
use Surface\Contracts\Toolkits\UI\ButtonRole;
use WeakReference;

/** What is filled in, and what would be done with it. */
public ?SyncForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        $view = WeakReference::create($this);
        $this->form->counter->onChange(static fn () => $view->get()?->refresh());
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

/** Whether anything would be deleted. */
public function deletes(): bool
{
    return $this->form->plan()?->deletions->isEmpty() === false;
}

/**
 * What each button is for. Return does not delete for good: there it presses Cancel, as Escape does.
 *
 * @return array{cancel: ButtonRole, start: ButtonRole}
 */
public function roles(): array
{
    return $this->deletes() && ! $this->form->toTrash
        ? ["cancel" => ButtonRole::DEFAULT_CANCEL, "start" => ButtonRole::NORMAL]
        : ["cancel" => ButtonRole::CANCEL, "start" => ButtonRole::DEFAULT];
}

/** @return list<string> What is copied and what is deleted, each in a line. */
public function amounts(): array
{
    if (is_null($plan = $this->form->plan())) {
        return ["Counting…"];
    }

    $format = app(Format::class);
    $lines = [];

    foreach ($plan->copies as $copies) {
        if (! $copies->isEmpty()) {
            $replaced = $copies->replaced === 0 ? "" : ", replacing ".number_format($copies->replaced);
            $lines[] = "Copy to the {$copies->to->word()}: {$format->files($copies->files)}, {$format->folders($copies->folders)}, {$format->amount($copies->bytes)}{$replaced}";
        }
    }

    foreach ($plan->deletions->sides as $side) {
        if ($this->deletes()) {
            $lines[] = "Delete on the {$side->word()}: {$format->files($plan->deletions->files($side))}, {$format->folders($plan->deletions->folders($side))}, {$format->amount($plan->deletions->bytes($side))}";
        }
    }

    return $lines ?: ["There is nothing to do: what is selected is alike already."];
}

public function useTrash(bool $toTrash): void
{
    $this->form->toTrash = $toTrash;
    $this->refresh();
}

public function start(): void
{
    if ($this->form->canStart()) {
        $this->answerDialog(true);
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
