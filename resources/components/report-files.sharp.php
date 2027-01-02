@template
{{-- What a report of the selected pairs is to be like. Where it goes is asked after this. --}}
<Column name="report-files" spacing="10" padding="20" minSize="420 0">
    <Label name="title" fill="horizontal" font="13 bold">File Compare Report</Label>
    <Label name="pairs" fill="horizontal" font="13">{{ count($this->form->pairs) === 1 ? '1 pair of files' : number_format(count($this->form->pairs)).' pairs of files' }}</Label>
    <RadioGroup name="format" :options="array_map(fn ($format) => $format->title(), Format::cases())" :selected="array_search($this->form->format, Format::cases(), true)" @change="writeAs" />
    <RadioGroup name="extent" :options="array_map(fn ($extent) => $extent->title(), Extent::cases())" :selected="array_search($this->form->extent, Extent::cases(), true)" @change="show" />
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">Save As…</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Palette;
use App\Text\Reporting\Extent;
use App\Text\Reporting\Format;
use App\Workspace\Forms\ReportForm;

/** What is filled in, and what would be done with it. */
public ?ReportForm $form = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function writeAs(int $place): void
{
    $this->form->format = Format::cases()[$place];
    $this->refresh();
}

public function show(int $place): void
{
    $this->form->extent = Extent::cases()[$place];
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
