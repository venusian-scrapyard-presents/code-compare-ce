@template
{{-- The new name of an item, or the rule that makes one for each of several. --}}
<Column name="rename-items" spacing="10" padding="20" minSize="460 0">
    <Label name="title" fill="horizontal" font="13 bold">Rename</Label>
    @if (! $this->form->isOfOne())
    <RadioGroup key="ways" name="ways" :options="['By a mask: * and ? stand for what differs', 'By a regular expression']" :selected="(int) $this->form->usesPattern" @change="choose" />
    @endif
    @if ($this->form->usesPattern)
    <TextInput key="pattern" name="pattern" fill="horizontal" :value="$this->form->pattern" placeholder="Find" @change="findPattern" @submit="start" />
    <TextInput key="replacement" name="replacement" fill="horizontal" :value="$this->form->replacement" placeholder="Replace with, $1 for the first group" @change="replaceWith" @submit="start" />
    @else
    <TextInput key="mask" name="mask" fill="horizontal" :value="$this->form->mask" placeholder="New name" @change="name" @submit="start" />
    @endif
    @if (! $this->form->isOfOne())
    <Column key="names" name="names" fill="horizontal" spacing="2">
        @foreach ($this->examples() as $place => $example)
        <Label :key="$place" fill="horizontal" font="12" truncate :color="$this->color('message')">{{ $example }}</Label>
        @endforeach
    </Column>
    @endif
    <Label name="problem" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ $this->form->problem() ?? ' ' }}</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Rename</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Workspace\Forms\RenameForm;
use InvalidArgumentException;

/** What is filled in, and what would be done with it. */
public ?RenameForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function choose(int $way): void
{
    $this->form->usesPattern = $way === 1;
    $this->refresh();
}

public function name(string $mask): void
{
    $this->form->mask = $mask;
    $this->refresh();
}

public function findPattern(string $pattern): void
{
    $this->form->pattern = $pattern;
    $this->refresh();
}

public function replaceWith(string $replacement): void
{
    $this->form->replacement = $replacement;
    $this->refresh();
}

/** @return list<string> The first few names with what becomes of them, and how many more there are. */
public function examples(): array
{
    try {
        $names = $this->form->names();
    } catch (InvalidArgumentException) {
        return [];
    }

    $shown = array_map(fn (array $pair) => "{$pair[0]}  →  {$pair[1]}", array_slice($names, 0, 6));

    return count($names) > 6 ? [...$shown, "and ".number_format(count($names) - 6)." more"] : $shown;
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
