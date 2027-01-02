@template
{{-- Where the selection is copied or moved to, how it is laid out there, and what that comes to. --}}
<Column name="transfer-to-folder" spacing="10" padding="20" minSize="500 0">
    <Label name="title" fill="horizontal" font="13 bold">{{ $this->verb() }} to Folder</Label>
    <Row name="target" fill="horizontal" spacing="6">
        <TextInput name="folder" fill="horizontal" :value="$this->typed ?? $this->form->counter->folder" placeholder="Folder" @change="type" @submit="accept" @blur="acceptTyped" />
        <Button name="choose" @click="browse">Choose…</Button>
    </Row>
    <RadioGroup name="structure" :options="$this->structures()" :selected="$this->place()" @change="layOut" />
    <Label name="amount" fill="horizontal" font="13">{{ $this->amount() }}</Label>
    <Label name="replaced" fill="horizontal" font="13 bold" wrap :color="$this->color('result-failed')">{{ $this->replaced() }}</Label>
    @if ($this->form->counter->count->hasHidden)
    <Checkbox key="hidden" name="include-hidden" :checked="$includeHidden" @change="includeHiddenItems">Include what the filters hide in the selected folders</Checkbox>
    @endif
    <Label name="problem" fill="horizontal" font="12" wrap :color="$this->color('result-failed')">{{ $this->form->problem() ?? ' ' }}</Label>
    <Row name="buttons" spacing="8" fill="horizontal">
        <Spacer />
        <Button name="cancel" role="cancel" @click="cancel">Cancel</Button>
        <Button name="start" role="default" :enabled="$this->form->canStart()" @click="start">{{ $this->verb() }}</Button>
    </Row>
</Column>
@endtemplate

@script
use App\Drawing\Format;
use App\Drawing\Palette;
use App\Folders\Transfers\Structure;
use App\Sessions\Session;
use App\Workspace\Forms\FolderTransferForm;
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
use WeakReference;

/** What is filled in, and what would be done with it. */
public ?FolderTransferForm $form = null;

public bool $includeHidden = false;

/** What is in the field and has not been taken as the folder. */
public ?string $typed = null;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        $view = WeakReference::create($this);
        $this->form->counter->onChange(static fn () => $view->get()?->refresh());
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

public function verb(): string
{
    return $this->form->counter->action->title();
}

public function type(string $folder): void
{
    $this->typed = $folder;
}

/** Return takes the folder that was typed, and starts when it was taken before. */
public function accept(string $folder): void
{
    $wasTaken = is_null($this->typed) || Session::typedPath($this->typed) === $this->form->counter->folder;
    $this->typed = $folder;
    $this->acceptTyped();

    if ($wasTaken) {
        $this->start();
    }
}

public function acceptTyped(): void
{
    if (! is_null($this->typed)) {
        $this->form->goTo(Session::typedPath($this->typed));
        $this->typed = null;
        $this->refresh();
    }
}

public function browse(): void
{
    $folder = $this->form->counter->folder;

    $this->openFile(new OpenRequest("Choose the folder to {$this->form->counter->action->verb()} to", $folder === "" ? null : $folder, choose: OpenKind::FOLDERS), function (OpenAnswered $answer): void {
        if (! is_null($answer->path)) {
            $this->typed = null;
            $this->form->goTo($answer->path);
            $this->refresh();
        }
    });
}

/** @return list<string> */
public function structures(): array
{
    return array_map(fn (Structure $structure) => $structure->title(), Structure::cases());
}

public function place(): int
{
    return array_search($this->form->counter->structure, Structure::cases(), true);
}

public function layOut(int $place): void
{
    $this->form->layOut(Structure::cases()[$place]);
    $this->refresh();
}

public function includeHiddenItems(bool $include): void
{
    $this->includeHidden = $include;
    $this->form->counter->includeHidden($include);
}

public function amount(): string
{
    if ($this->form->counter->isCounting()) {
        return "Counting…";
    }

    $format = app(Format::class);
    $plan = $this->form->counter->count;

    return implode(", ", [$format->files($plan->files), $format->folders($plan->folders), $format->amount($plan->bytes)]);
}

/** What is there already and would be lost, or a space. */
public function replaced(): string
{
    $plan = $this->form->counter->count;

    return match (true) {
        $this->form->counter->isCounting(), $plan->replaced === 0 => " ",
        default => "Replaces ".number_format($plan->replaced).($plan->replaced === 1 ? " file there" : " files there").($plan->newer > 0 ? ", ".number_format($plan->newer)." of them newer." : "."),
    };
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
