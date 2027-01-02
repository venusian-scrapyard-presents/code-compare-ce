@template
{{-- The name of a new folder, and the sides it is made on. --}}
<Column name="new-folder" spacing="10" padding="20" minSize="460 0">
    <Label name="title" fill="horizontal" font="13 bold">New Folder</Label>
    <TextInput name="name" fill="horizontal" :value="$this->form->name" placeholder="Name" @change="name" @submit="start" />
    @foreach ($this->form->offered as $side)
    <Column :key="$side->name" :name="$side->word()" fill="horizontal" spacing="2">
        <Checkbox name="chosen" :checked="in_array($side, $this->form->sides, true)" @change="fn (bool $chosen) => $this->choose($side, $chosen)">On the {{ $side->word() }}, in</Checkbox>
        <Label name="folder" fill="horizontal" font="12" wrap margin="0 0 0 20" :color="$this->color('message')">{{ $this->form->place($side) }}</Label>
    </Column>
    @endforeach
    <Label name="problem" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ $this->form->problem() ?? ' ' }}</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Make</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Folders\Side;
use App\Workspace\Forms\NewFolderForm;

/** What is filled in, and what would be done with it. */
public ?NewFolderForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function name(string $name): void
{
    $this->form->name = $name;
    $this->refresh();
}

public function choose(Side $side, bool $isChosen): void
{
    $this->form->choose($side, $isChosen);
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
