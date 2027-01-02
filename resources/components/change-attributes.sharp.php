@template
{{-- Who may read, write and run the selected items. --}}
<Column name="change-attributes" spacing="10" padding="20" minSize="420 0">
    <Label name="title" fill="horizontal" font="13 bold">Attributes</Label>
    @foreach ($this->form::all() as $who => $permissions)
    <Row :key="$who" :name="strtolower($who)" fill="horizontal" spacing="12">
        <Label name="who" font="13" minSize="60 0" maxSize="60 0">{{ $who }}</Label>
        @foreach ($permissions as $what => $bit)
        <Checkbox :key="$what" :name="'bit-'.$bit" :checked="$this->form->has($bit) ?? false" @change="fn (bool $allowed) => $this->set($bit, $allowed)">{{ $what }}{{ is_null($this->form->has($bit)) ? ' (some)' : '' }}</Checkbox>
        @endforeach
    </Row>
    @endforeach
    <Label name="note" fill="horizontal" font="12" wrap :color="$this->color('message')">What is in a selected folder keeps its own. What you do not touch here stays as it is on each item.</Label>
    <Label name="problem" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ $this->form->problem() ?? ' ' }}</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Change</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Workspace\Forms\PermissionsForm;

/** What is filled in, and what would be done with it. */
public ?PermissionsForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function set(int $bit, bool $isAllowed): void
{
    $this->form->set($bit, $isAllowed);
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
