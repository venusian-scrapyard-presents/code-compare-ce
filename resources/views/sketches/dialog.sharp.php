@template
<Column name="page" fill spacing="12" padding="20">
    <Row name="buttons" spacing="10">
        <Button name="ask" @click="ask">How to compare…</Button>
    </Row>
    <Label name="summary" font="13 bold">{{ $summary }}</Label>
    @foreach ($lines as $place => $line)
    <Label :key="$place" font="13">{{ $line }}</Label>
    @endforeach
    <Spacer />
    <Label name="clock" font="12">{{ "The window has counted {$this->seconds} seconds, with the dialog open or not." }}</Label>
</Column>
@endtemplate

@script
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Surface\Contracts\Toolkits\Mail\Windows\DialogAnswered;

public string $summary = 'Nothing asked yet.';

/** @var list<string> what was answered last */
public array $lines = [];

/** @var array<string, mixed> what the dialog begins with: what it answered last */
public array $options = [];

public int $seconds = 0;

public function mounted(): void
{
    if (! $this->wasMounted()) {
        app(LoopInterface::class)->every(1.0, function (): void {
            $this->seconds++;
            $this->refresh();
        }, 'dialog-sketch-clock');
    }

    parent::mounted();
}

public function ask(): void
{
    $this->presentDialog('views.sketches.dialog-options', $this->options, function (DialogAnswered $answer): void {
        if ($answer->cancelled) {
            $this->summary = 'The dialog was cancelled: nothing changed.';
        } else {
            $this->options = $answer->answer;
            $this->summary = 'Started.';
            $this->lines = [
                'Compare by: '.['size and date', 'content', 'rules'][$this->options['way']],
                'Folders inside folders: '.($this->options['deep'] ? 'yes' : 'no'),
                'Hidden ones among them: '.($this->options['deep'] && $this->options['hidden'] ? 'yes' : 'no'),
                'Name: '.($this->options['name'] === '' ? '(none)' : $this->options['name']),
            ];
        }
        $this->refresh();
    });
}
@endscript
