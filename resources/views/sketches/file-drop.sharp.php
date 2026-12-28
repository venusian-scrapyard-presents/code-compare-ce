@template
<Column name="page" fill spacing="12" padding="20" :background="$this->shade('the window')"
    @drop="fn (array $paths) => $this->dropped('the window', $paths)"
    @dragEnter="fn (float $x, float $y, ?int $count) => $this->hovered('the window', $x, $y, $count)"
    @dragMove="fn (float $x, float $y, ?int $count) => $this->hovered('the window', $x, $y, $count)"
    @dragLeave="fn () => $this->left('the window')">
    <Label name="hover" font="13">{{ $this->hovering() }}</Label>
    <Row fill="horizontal" spacing="16" homogeneous minSize="0 150" maxSize="0 150">
        <Column name="left" key="left" fill padding="16" spacing="6" cornerRadius="8" :border="$this->edge('the left panel')" :background="$this->shade('the left panel')"
            @drop="fn (array $paths) => $this->dropped('the left panel', $paths)"
            @dragEnter="fn (float $x, float $y, ?int $count) => $this->hovered('the left panel', $x, $y, $count)"
            @dragMove="fn (float $x, float $y, ?int $count) => $this->hovered('the left panel', $x, $y, $count)"
            @dragLeave="fn () => $this->left('the left panel')">
            <Label font="15 bold">Left panel</Label>
            <Label font="13">Drop files or folders here</Label>
        </Column>
        @if ($rightAccepts)
        <Column name="right" key="right" fill padding="16" spacing="6" cornerRadius="8" :border="$this->edge('the right panel')" :background="$this->shade('the right panel')"
            @drop="fn (array $paths) => $this->dropped('the right panel', $paths)"
            @dragEnter="fn (float $x, float $y, ?int $count) => $this->hovered('the right panel', $x, $y, $count)"
            @dragMove="fn (float $x, float $y, ?int $count) => $this->hovered('the right panel', $x, $y, $count)"
            @dragLeave="fn () => $this->left('the right panel')">
            <Label font="15 bold">Right panel</Label>
            <Label font="13">Drop files or folders here</Label>
        </Column>
        @else
        <Column name="right" key="right" fill padding="16" spacing="6" cornerRadius="8" :border="$this->edge('the right panel')" :background="$this->shade('the right panel')">
            <Label font="15 bold">Right panel</Label>
            <Label font="13">Accepts nothing: a drop goes to the window</Label>
        </Column>
        @endif
    </Row>
    <Checkbox name="accepts" :checked="$rightAccepts" @change="allowRight">The right panel accepts files</Checkbox>
    <Label name="summary" font="13 bold">{{ $summary }}</Label>
    <ScrollView name="list" fill spacing="4">
        @foreach ($entries as $place => $entry)
        <Label :key="$place" font="13">{{ $entry }}</Label>
        @endforeach
    </ScrollView>
</Column>
@endtemplate

@script
public bool $rightAccepts = true;

/** What the drag is over, or null while there is none. */
public ?string $over = null;

public float $x = 0.0;

public float $y = 0.0;

/** How many files the drag carries, null when the system has not said. */
public ?int $count = null;

public string $summary = 'Nothing dropped yet.';

/** @var list<string> what was dropped last, in the order received */
public array $entries = [];

public function hovered(string $where, float $x, float $y, ?int $count): void
{
    $this->over = $where;
    $this->x = $x;
    $this->y = $y;
    $this->count = $count;
}

public function left(string $where): void
{
    if ($this->over === $where) {
        $this->over = null;
    }
}

/**
 * @param list<string> $paths
 */
public function dropped(string $where, array $paths): void
{
    $carried = is_null($this->count) ? 'an unknown number' : (string) $this->count;
    $this->summary = count($paths)." dropped on {$where}. While it hovered, the drag carried {$carried}.";
    $this->entries = array_map(
        static fn (int $place, string $path): string => ($place + 1).'. '.(is_dir($path) ? 'Folder' : 'File').": {$path}",
        array_keys($paths),
        $paths,
    );
    $this->over = null;
    $this->count = null;
}

public function allowRight(bool $accepts): void
{
    $this->rightAccepts = $accepts;
}

public function hovering(): string
{
    if (is_null($this->over)) {
        return 'Drag files or folders over this window.';
    }

    $carried = is_null($this->count) ? 'Files' : $this->count.($this->count === 1 ? ' item' : ' items');

    return sprintf('%s over %s, at %.0f, %.0f', $carried, $this->over, $this->x, $this->y);
}

public function edge(string $where): string
{
    return $this->over === $where ? '2 #0A84FF' : '2 #8E8E93';
}

public function shade(string $where): ?string
{
    return $this->over === $where ? '#0A84FF33' : null;
}
@endscript
