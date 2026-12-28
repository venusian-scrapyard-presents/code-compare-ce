@template
{{-- The dialog that says what copying or moving the selection would do, and asks whether to do it. It opens
     at once, and can be agreed to when all is counted. --}}
<Column name="transfer-files" spacing="10" padding="20" minSize="460 0">
    <Label name="title" fill="horizontal" font="13 bold">{{ $this->title() }}</Label>
    <Column name="places" fill="horizontal" spacing="2">
        <Label name="from" fill="horizontal" font="12" wrap :color="$this->color('message')">From: {{ $this->folder($this->counter->to->other()) }}</Label>
        <Label name="to" fill="horizontal" font="12" wrap :color="$this->color('message')">To: {{ $this->folder($this->counter->to) }}</Label>
    </Column>
    <Label name="amount" fill="horizontal" font="13">{{ $this->amount() }}</Label>
    <Label name="replaced" fill="horizontal" font="13" wrap>{{ $this->replaced() }}</Label>
    @if ($this->newer() !== '')
    <Label key="newer" name="newer" fill="horizontal" font="13 bold" wrap :color="$this->color('result-failed')">{{ $this->newer() }}</Label>
    @endif
    @if ($this->moves())
    <Label key="moving" name="moving" fill="horizontal" font="13" wrap>Each file is taken away from the {{ $this->counter->to->other()->word() }} once its copy has been checked.</Label>
    @endif
    @if ($this->counter->count->hasHidden)
    <Column key="filters" name="filters" fill="horizontal" spacing="6">
        <Label font="13 bold">Filters:</Label>
        <Label name="hidden" fill="horizontal" font="13" wrap>Selected folder(s) contain items hidden by display or file filters.</Label>
        <Checkbox name="include-hidden" :checked="$includeHidden" @change="includeHiddenItems">Include hidden items in operation</Checkbox>
    </Column>
    @endif
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" :role="$this->roles()['cancel']" @click="cancel">Cancel</Button>
        <Button name="start" :role="$this->roles()['start']" :enabled="$this->canStart()" @click="start">{{ $this->counter->action->title() }}</Button>
    </Row>
</Column>
@endtemplate

@script
use WeakReference;
use App\Drawing\Format;
use App\Drawing\Palette;
use App\Folders\Side;
use App\Folders\Transfers\Action;
use App\Workspace\TransferCounter;
use Surface\Contracts\Toolkits\UI\ButtonRole;

/** Makes the plan while the dialog is open. */
public ?TransferCounter $counter = null;

public bool $includeHidden = false;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        $view = WeakReference::create($this);
        $this->counter->onChange(static fn () => $view->get()?->refresh());
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function moves(): bool
{
    return $this->counter->action === Action::MOVE;
}

/**
 * What each button is for. Return copies, but it does not move: there it presses Cancel, as Escape does.
 *
 * @return array{cancel: ButtonRole, start: ButtonRole}
 */
public function roles(): array
{
    return $this->moves()
        ? ['cancel' => ButtonRole::DEFAULT_CANCEL, 'start' => ButtonRole::NORMAL]
        : ['cancel' => ButtonRole::CANCEL, 'start' => ButtonRole::DEFAULT];
}

public function title(): string
{
    return "{$this->counter->action->title()} to ".ucfirst($this->counter->to->word());
}

public function folder(Side $side): string
{
    return $this->counter->count->tree->base($side);
}

/** The files, the folders and the bytes that would go to the other side. */
public function amount(): string
{
    if ($this->counter->isCounting()) {
        return 'Counting…';
    }

    $format = app(Format::class);
    $plan = $this->counter->count;

    return implode(', ', [$format->files($plan->files), $format->folders($plan->folders), $format->amount($plan->bytes)]);
}

public function replaced(): string
{
    $count = $this->counter->count->replaced;
    $side = $this->counter->to->word();

    return match (true) {
        $this->counter->isCounting() => ' ',
        $count === 0 => "No file on the {$side} is replaced.",
        $count === 1 => "1 file on the {$side} will be replaced.",
        default => number_format($count)." files on the {$side} will be replaced.",
    };
}

/** The warning that newer files would be lost, or nothing. */
public function newer(): string
{
    $plan = $this->counter->count;

    return match (true) {
        $this->counter->isCounting(), $plan->newer === 0 => '',
        $plan->newer === $plan->replaced && $plan->newer === 1 => 'Warning: it is newer than the file that takes its place.',
        $plan->newer === $plan->replaced => 'Warning: all of them are newer than the files that take their place.',
        $plan->newer === 1 => 'Warning: 1 of them is newer than the file that takes its place.',
        default => 'Warning: '.number_format($plan->newer).' of them are newer than the files that take their place.',
    };
}

public function canStart(): bool
{
    return $this->counter->plan()?->isEmpty() === false;
}

public function includeHiddenItems(bool $include): void
{
    $this->includeHidden = $include;
    $this->counter->includeHidden($include);
}

public function start(): void
{
    if ($this->canStart()) {
        $this->answerDialog($this->counter->plan());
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
