@template
<Column fill spacing="10" padding="16">
    <Row name="top">
        <Button name="new" @click="open">New Tab</Button>
    </Row>
    <TabView name="tabs" fill minSize="300 200" :selected="$this->place()" @change="chosen" @close="close" @reorder="reorder">
        @foreach ($tabs as $id => $title)
        <Tab :key="$id" :name="$id" :title="$title" :changed="isset($changed[$id])" :closable="$id !== 'always'" spacing="12" padding="16">
            <Label font="15 bold">{{ $title }}</Label>
            <TextInput name="field" placeholder="Type here, then open, close and drag other tabs" />
            <Checkbox name="changed" :checked="isset($changed[$id])" @change="fn (bool $on) => $this->mark($id, $on)">Changed</Checkbox>
            @if ($id === 'always')
            <Canvas name="stage" :surface="$picture->surface" align="start" minSize="333 90" maxSize="333 90" @attached="sized" @resized="sized" />
            @endif
            @if ($id === 'locked')
            <Checkbox name="unlock" :checked="$unlocked" @change="unlock">This tab may close</Checkbox>
            @endif
        </Tab>
        @endforeach
    </TabView>
    <Label name="last" font="13">{{ $last }}</Label>
</Column>
@endtemplate

@script
use App\Runner\Sketches\Drawing\CanvasPicture;
use Surface\Fonts\Text;
use Surface\Drawing\CommandBuffer;

/** What the canvas of the first tab shows. */
public ?CanvasPicture $picture = null;

/** @var array<string, string> each tab's title, by its key, in the order of the bar */
public array $tabs = [
    'always' => 'Always open',
    'locked' => 'Locked',
    'long' => 'A title much too long for its tab, cut at the end',
];

/** @var array<string, true> the tabs that are marked */
public array $changed = [];

public string $at = 'always';

public bool $unlocked = false;

public int $opened = 0;

public string $last = 'Nothing asked yet.';

public function mounted(): void
{
    parent::mounted();

    $this->picture = new CanvasPicture('sketch.tabs', $this->picture(...));
}

public function sized(int $width, int $height, float $scale): void
{
    $this->picture->draw();
}

private function picture(CommandBuffer $buffer, float $width, float $height): void
{
    $buffer->paint(0xFF0A84FF);
    $line = Text::line('A canvas on this page', 'code', 13.0);

    if (! is_null($line)) {
        $buffer->glyphs($line, 16.0, $height / 2 + 5.0, 0xFFFFFFFF);
    }
}

public function place(): int
{
    return (int) array_search($this->at, array_keys($this->tabs), true);
}

public function open(): void
{
    $id = 'tab-'.++$this->opened;
    $this->tabs[$id] = "Tab {$this->opened}";
    $this->at = $id;
    $this->last = "Opened: {$this->tabs[$id]}.";
}

public function chosen(int $index, string $id): void
{
    $this->at = $id;
}

public function close(string $id): void
{
    if (($id === 'locked') && ! $this->unlocked) {
        $this->last = 'Refused: Locked stays until its box is ticked.';

        return;
    }

    $place = (int) array_search($id, array_keys($this->tabs), true);
    $this->last = "Closed: {$this->tabs[$id]}.";
    unset($this->tabs[$id], $this->changed[$id]);

    // The tab that takes its place is shown, or the last.
    if ($this->at === $id) {
        $this->at = array_keys($this->tabs)[min($place, count($this->tabs) - 1)];
    }
}

/**
 * @param list<string> $ids
 */
public function reorder(array $ids): void
{
    $this->tabs = array_merge(array_flip($ids), $this->tabs);
    $this->last = 'Reordered: '.implode(', ', $this->tabs).'.';
}

public function mark(string $id, bool $on): void
{
    if ($on) {
        $this->changed[$id] = true;
    } else {
        unset($this->changed[$id]);
    }
}

public function unlock(bool $on): void
{
    $this->unlocked = $on;
}
@endscript
