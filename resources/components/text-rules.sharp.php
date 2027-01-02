@template
{{-- Which differences count between two texts, and how their lines are put side by side. --}}
<Column name="text-rules" spacing="8" padding="20" minSize="480 0">
    <Label name="title" fill="horizontal" font="13 bold">Rules</Label>
    <Label name="important" fill="horizontal" font="12" :color="$this->color('message')">These differences are important:</Label>
    <Checkbox name="leading" :checked="$this->form->settings->importance->leadingWhitespace" @change="fn (bool $counts) => $this->weigh(leadingWhitespace: $counts)">Spaces and tabs at the start of a line</Checkbox>
    <Checkbox name="embedded" :checked="$this->form->settings->importance->embeddedWhitespace" @change="fn (bool $counts) => $this->weigh(embeddedWhitespace: $counts)">Spaces and tabs within a line</Checkbox>
    <Checkbox name="trailing" :checked="$this->form->settings->importance->trailingWhitespace" @change="fn (bool $counts) => $this->weigh(trailingWhitespace: $counts)">Spaces and tabs at the end of a line</Checkbox>
    <Checkbox name="case" :checked="$this->form->settings->importance->caseSensitive" @change="fn (bool $counts) => $this->weigh(caseSensitive: $counts)">Capital and small letters</Checkbox>
    <Checkbox name="endings" :checked="$this->form->settings->compareLineEndings" @change="fn (bool $counts) => $this->change(compareLineEndings: $counts)">Line endings (Windows, Unix, Mac)</Checkbox>
    <Checkbox name="orphans" :checked="$this->form->settings->orphansAlwaysImportant" @change="fn (bool $counts) => $this->change(orphansAlwaysImportant: $counts)">Any line on one side only, also a blank one</Checkbox>
    <Label name="aligning" fill="horizontal" font="12" margin="8 0 0 0" :color="$this->color('message')">Lines are put side by side:</Label>
    <RadioGroup name="ways" :options="$this->ways()" :selected="array_search($this->form->settings->alignment, AlignmentMode::cases(), true)" @change="align" />
    <Row name="skew" fill="horizontal" spacing="8">
        <Label name="skew-label" font="13" align="start center">Lines to look ahead for a match:</Label>
        <TextInput name="skew-lines" minSize="80 0" maxSize="80 0" :value="$this->form->skew" :enabled="$this->form->looksAhead()" @change="lookAhead" @submit="start" />
    </Row>
    <Checkbox name="closeness" :checked="$this->form->settings->closenessMatching" :enabled="$this->form->canPairByCloseness()" @change="fn (bool $pairs) => $this->change(closenessMatching: $pairs)">Pair changed lines by how alike they are</Checkbox>
    <Checkbox name="apart" :checked="$this->form->settings->neverAlignDifferences" @change="fn (bool $never) => $this->change(neverAlignDifferences: $never)">Never put lines that differ side by side</Checkbox>
    <Checkbox name="for-new" margin="8 0 0 0" :checked="$this->form->isForNew" @change="useForNew">Use these rules for new text comparisons too</Checkbox>
    @if ($this->form->losesHistory)
    <Label key="history" name="history" fill="horizontal" font="12" wrap :color="$this->color('message')">What was changed in the texts stays, but with other rules it can no longer be undone.</Label>
    @endif
    <Label name="problem" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ $this->form->problem() ?? ' ' }}</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        <Button name="defaults" @click="reset">Defaults</Button>
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Compare</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Text\Alignment\AlignmentMode;
use App\Workspace\Forms\RulesForm;

/** What is filled in. */
public ?RulesForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

/** @return list<string> */
public function ways(): array
{
    return array_map(fn (AlignmentMode $mode) => $mode->title(), AlignmentMode::cases());
}

public function weigh(bool ...$changes): void
{
    $this->form->weigh(...$changes);
    $this->refresh();
}

public function change(bool ...$changes): void
{
    $this->form->change(...$changes);
    $this->refresh();
}

public function align(int $place): void
{
    $this->form->change(alignment: AlignmentMode::cases()[$place]);
    $this->refresh();
}

public function lookAhead(string $typed): void
{
    $this->form->skew = $typed;
    $this->refresh();
}

public function useForNew(bool $uses): void
{
    $this->form->isForNew = $uses;
    $this->refresh();
}

public function reset(): void
{
    $this->form->reset();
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
