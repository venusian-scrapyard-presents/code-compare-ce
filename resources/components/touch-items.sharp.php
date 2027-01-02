@template
{{-- The time the selected items are to have. --}}
<Column name="touch-items" spacing="10" padding="20" minSize="420 0">
    <Label name="title" fill="horizontal" font="13 bold">Touch</Label>
    @if ($this->form->hasOther())
    <RadioGroup key="ways" name="ways" :options="['Set the time to', 'Take the time of the other side']" :selected="(int) $this->form->takesOther" @change="choose" />
    @endif
    @if (! $this->form->takesOther)
    <TextInput key="time" name="time" fill="horizontal" :value="$this->form->time" placeholder="2027-01-31 13:45:00" @change="type" @submit="start" />
    @endif
    <Label name="note" fill="horizontal" font="12" wrap :color="$this->color('message')">What is in a selected folder keeps its own time.</Label>
    <Label name="problem" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ $this->form->problem() ?? ' ' }}</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Set Time</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Workspace\Forms\TouchForm;

/** What is filled in, and what would be done with it. */
public ?TouchForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function choose(int $way): void
{
    $this->form->takesOther = $way === 1;
    $this->refresh();
}

public function type(string $time): void
{
    $this->form->time = $time;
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
