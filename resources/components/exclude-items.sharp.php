@template
{{-- How much is left out of the comparison with the selected items. --}}
<Column name="exclude-items" spacing="10" padding="20" minSize="460 0">
    <Label name="title" fill="horizontal" font="13 bold">Exclude from this comparison</Label>
    <RadioGroup name="reach" :options="array_column($this->form->choices(), 1)" :selected="$this->place()" @change="choose" />
    <Label name="masks" fill="horizontal" font="12" truncate :color="$this->color('message')">Adds {{ $this->form->masks() }} to the filter</Label>
    <Label name="note" fill="horizontal" font="12" wrap :color="$this->color('message')">Nothing is changed on disk. Take it out of the Filters field to compare it again.</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Exclude</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Workspace\Forms\ExcludeForm;

/** What is filled in, and what would be done with it. */
public ?ExcludeForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function place(): int
{
    return array_search($this->form->reach, array_column($this->form->choices(), 0), true);
}

public function choose(int $place): void
{
    $this->form->reach = $this->form->choices()[$place][0];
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
