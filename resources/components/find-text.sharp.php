@template
{{-- What to search the texts for, how, and what to put in its place. --}}
<Column name="find-text" spacing="10" padding="20" minSize="480 0">
    <Label name="title" fill="horizontal" font="13 bold">{{ $this->form->isReplacing ? 'Find and Replace' : 'Find' }}</Label>
    <TextInput name="text" fill="horizontal" :value="$this->form->query->text" placeholder="Find" @change="search" @submit="start" />
    @if ($this->form->isReplacing)
    <TextInput key="replacement" name="replacement" fill="horizontal" :value="$this->form->query->replacement" :placeholder="$this->form->query->isExpression ? 'Replace with, $1 for the first group' : 'Replace with'" @change="replaceWith" @submit="start" />
    @endif
    <Row name="ways" fill="horizontal" spacing="16">
        <Checkbox name="case" :checked="$this->form->query->matchesCase" @change="matchCase">Match case</Checkbox>
        <Checkbox name="words" :checked="$this->form->query->wholeWords" @change="matchWords">Whole words</Checkbox>
        <Checkbox name="expression" :checked="$this->form->query->isExpression" @change="useExpression">Regular expression</Checkbox>
        <Checkbox name="wrap" :checked="$this->form->query->wraps" @change="wrap">Wrap around</Checkbox>
    </Row>
    <RadioGroup name="sides" horizontal :options="array_column(SearchedSides::cases(), 'value')" :selected="array_search($this->form->query->sides, SearchedSides::cases(), true)" @change="searchIn" />
    <Label name="problem" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ $this->form->problem() ?? ' ' }}</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        @if ($this->form->isReplacing)
        <Button key="all" name="all" :enabled="$this->form->canStart()" @click="replaceAll">Replace All</Button>
        @endif
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Find</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Text\Searching\SearchedSides;
use App\Workspace\Forms\FindForm;

/** What is filled in, and what would be done with it. */
public ?FindForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function search(string $text): void
{
    $this->ask(text: $text);
}

public function replaceWith(string $text): void
{
    $this->ask(replacement: $text);
}

public function matchCase(bool $matches): void
{
    $this->ask(matchesCase: $matches);
}

public function matchWords(bool $whole): void
{
    $this->ask(wholeWords: $whole);
}

public function useExpression(bool $uses): void
{
    $this->ask(isExpression: $uses);
}

public function wrap(bool $wraps): void
{
    $this->ask(wraps: $wraps);
}

public function searchIn(int $place): void
{
    $this->ask(sides: SearchedSides::cases()[$place]);
}

public function start(): void
{
    $this->finish(replacesAll: false);
}

public function replaceAll(): void
{
    $this->finish(replacesAll: true);
}

private function ask(string|bool|SearchedSides ...$changes): void
{
    $this->form->query = $this->form->query->with(...$changes);
    $this->refresh();
}

private function finish(bool $replacesAll): void
{
    if ($this->form->canStart()) {
        $this->form->replacesAll = $replacesAll;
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
