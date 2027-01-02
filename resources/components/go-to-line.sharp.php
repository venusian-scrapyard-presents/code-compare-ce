@template
{{-- The line of a side to go to. --}}
<Column name="go-to-line" spacing="10" padding="20" minSize="360 0">
    <Label name="title" fill="horizontal" font="13 bold">Go to Line</Label>
    <TextInput name="line" fill="horizontal" :value="$this->form->typed" placeholder="Line, or line:column" @change="type" @submit="start" />
    <RadioGroup name="sides" horizontal :options="['Left side', 'Right side']" :selected="array_search($this->form->side, Side::cases(), true)" @change="choose" />
    <Label name="problem" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ $this->form->problem() ?? ' ' }}</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Go</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Text\Side;
use App\Workspace\Forms\GoToForm;

/** What is filled in. */
public ?GoToForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function type(string $typed): void
{
    $this->form->typed = $typed;
    $this->refresh();
}

public function choose(int $place): void
{
    $this->form->side = Side::cases()[$place];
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
