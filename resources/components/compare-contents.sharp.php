@template
{{-- The dialog that asks how to compare the contents of the selection. It opens at once, and what the
     selection comes to fills in as it is counted. --}}
<Column name="compare-contents" spacing="10" padding="20" minSize="420 0">
    <Label font="13 bold">Selection:</Label>
    <Row name="selection" fill="horizontal" spacing="12" justify="center">
        @foreach ($this->sides() as $side)
        <Column :key="$side->name" :name="$this->sideName($side)" minSize="130 0" maxSize="130 0" align="start center" spacing="2">
            @foreach ($this->counts($side) as $place => $text)
            <Label :key="$place" fill="horizontal" textAlign="center" font="13">{{ $text }}</Label>
            @endforeach
        </Column>
        @if ($side === Side::LEFT)
        <Canvas key="figure" name="figure" :surface="$this->figure()->surface" minSize="88 48" maxSize="88 48" align="center center" @attached="drawFigure" @resized="drawFigure" />
        @endif
        @endforeach
    </Row>
    <Label name="counting" fill="horizontal" textAlign="center" font="11">{{ $this->counter->isCounting() ? 'Counting…' : ' ' }}</Label>
    <Label font="13 bold">Action:</Label>
    <Label font="13">Compare contents of selected files, folders.</Label>
    <RadioGroup name="method" :options="$this->methods()" :selected="$this->place()" @change="choose" />
    @if ($this->counter->count->hasHidden)
    <Column key="filters" name="filters" fill="horizontal" spacing="6">
        <Label font="13 bold">Filters:</Label>
        <Label name="hidden" fill="horizontal" font="13" wrap>Selected folder(s) contain items hidden by display or file filters.</Label>
        <Checkbox name="include-hidden" :checked="$includeHidden" @change="includeHiddenItems">Include hidden items in operation</Checkbox>
    </Column>
    @endif
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel">Cancel</Button>
        <Button name="start" role="default" @click="start">Start</Button>
    </Row>
</Column>
@endtemplate

@script
use WeakReference;
use App\Drawing\Drawing;
use App\Drawing\Format;
use App\Drawing\Palette;
use App\Drawing\Shapes;
use App\Drawing\Sheet;
use App\Folders\Contents\Method;
use App\Folders\Side;
use App\Workspace\ContentAnswer;
use App\Workspace\SelectionCounter;
use Surface\Drawing\CommandBuffer;

/** Counts the selection while the dialog is open. */
public ?SelectionCounter $counter = null;

public Method $method = Method::RULES;

public bool $includeHidden = false;

private ?Sheet $figure = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        $view = WeakReference::create($this);
        $this->counter->onChange(static fn () => $view->get()?->refresh());
    }

    parent::mounted();
}

/** @return list<Side> */
public function sides(): array
{
    return Side::cases();
}

public function sideName(Side $side): string
{
    return $side === Side::LEFT ? 'left-count' : 'right-count';
}

/** @return list<string> the files, the folders and the bytes selected on a side */
public function counts(Side $side): array
{
    $format = app(Format::class);
    $count = $this->counter->count;

    return [
        $format->files($count->files[$side->value]),
        $format->folders($count->folders[$side->value]),
        $format->amount($count->bytes[$side->value]),
    ];
}

/** @return list<string> */
public function methods(): array
{
    return array_map(fn (Method $method) => $method->title(), Method::cases());
}

public function place(): int
{
    return array_search($this->method, Method::cases(), true);
}

public function choose(int $place): void
{
    $this->method = Method::cases()[$place];
}

public function includeHiddenItems(bool $include): void
{
    $this->includeHidden = $include;
    $this->counter->includeHidden($include);
}

public function start(): void
{
    $this->answerDialog(new ContentAnswer($this->method, $this->includeHidden));
}

public function figure(): Sheet
{
    return $this->figure ??= new Sheet('compare-contents-figure', $this->picture(...));
}

public function drawFigure(): void
{
    $this->figure()->draw();
}

private function picture(float $width, float $height, bool $isWhole): ?Drawing
{
    if (! $isWhole) {
        return null;
    }

    $buffer = new CommandBuffer;
    new Shapes(Palette::configured())->panes($buffer, ($width - 88.0) / 2, ($height - 48.0) / 2);

    return new Drawing($buffer->finish());
}
@endscript
