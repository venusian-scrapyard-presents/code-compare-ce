@template
<Column fill spacing="8" padding="16">
    <Canvas name="stage" :surface="$picture->surface" fill :cursors="$cursors" :tooltips="$tooltips"
        @attached="sized" @resized="sized" @press="pressed" @release="released" @move="moved"
        @enter="entered" @leave="left" @scroll="scrolled" />
    <Label font="13">Button: {{ $button }}</Label>
    <Label font="13">Pointer: {{ $pointer }}</Label>
    <Label font="13">Scroll: {{ $scroll }}</Label>
</Column>
@endtemplate

@script
use App\Runner\Sketches\Drawing\CanvasPicture;
use Surface\Fonts\Text;
use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandBuffer;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Drawing\Commands\Path;
use Surface\Contracts\Drawing\Commands\Rect;
use Surface\Contracts\Drawing\Commands\Stroke;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;

public ?CanvasPicture $picture = null;

/** @var list<CanvasCursor> */
public array $cursors = [];

/** @var list<CanvasTooltip> */
public array $tooltips = [];

public string $button = 'none yet';

public string $pointer = 'not seen yet';

public string $scroll = 'none yet';

/** @var array{float, float} the canvas's width and height in points */
public array $extent = [0.0, 0.0];

/** @var array{float, float}|null where the dot is: at the last press, and then wherever it is dragged */
public ?array $dot = null;

/** How far down the list is scrolled, in points. */
public float $offset = 0.0;

public float $rowHeight = 24.0;

/** @var list<string> */
public array $names = [
    'a-label-with-a-name-longer-than-its-column.txt',
    'another-label-that-does-not-fit-where-it-is.txt',
    'the-third-label-is-the-longest-one-of-them-all.txt',
];

public function mounted(): void
{
    parent::mounted();

    $this->picture = new CanvasPicture('sketch.canvas-pointer', $this->picture(...));
}

public function sized(int $width, int $height, float $scale): void
{
    $this->extent = [$width / $scale, $height / $scale];
    $this->arrange();
}

public function pressed(float $x, float $y, PointerButton $button, int $clicks, Modifiers $modifiers): void
{
    $this->button = "{$button->value} pressed {$this->at($x, $y)}, click {$clicks}{$this->with($modifiers)}";
    $this->dot = [$x, $y];
    $this->picture->draw();
}

public function released(float $x, float $y, PointerButton $button, int $clicks, Modifiers $modifiers): void
{
    $this->button = "{$button->value} released {$this->at($x, $y)}, click {$clicks}{$this->with($modifiers)}";
    $this->dot = [$x, $y];
    $this->picture->draw();
}

/** @param list<PointerButton> $buttons */
public function moved(float $x, float $y, array $buttons, Modifiers $modifiers): void
{
    $held = implode(' and ', array_column($buttons, 'value'));
    $this->pointer = ($held === '' ? 'moved ' : "dragged {$held} ").$this->at($x, $y).$this->with($modifiers);

    if ($buttons !== []) {
        $this->dot = [$x, $y];
        $this->picture->draw();
    }
}

public function entered(float $x, float $y, Modifiers $modifiers): void
{
    $this->pointer = "came in {$this->at($x, $y)}{$this->with($modifiers)}";
}

public function left(float $x, float $y, Modifiers $modifiers): void
{
    $this->pointer = "went off {$this->at($x, $y)}{$this->with($modifiers)}";
}

public function scrolled(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): void
{
    $this->scroll = sprintf('%.1f across, %.1f down, in %s%s', $dx, $dy, $precise ? 'points' : 'lines', $this->with($modifiers));
    $farthest = max(0.0, 200 * $this->rowHeight - $this->list()->height);
    $this->offset = min($farthest, max(0.0, $this->offset - $dy * ($precise ? 1.0 : $this->rowHeight)));
    $this->arrange();
}

/** Puts the cursors and the tooltips where the picture is drawn, and draws it. */
private function arrange(): void
{
    [$text, $edge, $refused] = $this->regions();
    $this->cursors = [
        new CanvasCursor($text, Cursor::TEXT),
        new CanvasCursor($edge, Cursor::RESIZE_HORIZONTAL),
        new CanvasCursor($refused, Cursor::NOT_ALLOWED),
    ];

    $this->tooltips = [];
    foreach ($this->names as $index => $name) {
        $this->tooltips[] = new CanvasTooltip($this->label($index), $name);
    }

    $list = $this->list();
    foreach ($this->rows() as $row => $top) {
        // A row that shows in part has its tooltip where it shows.
        $shown = max($top, $list->y);
        $height = min($top + $this->rowHeight, $list->y + $list->height) - $shown;

        if ($height > 0.0) {
            $this->tooltips[] = new CanvasTooltip(new Rect($list->x, $shown, $list->width, $height), $this->row($row));
        }
    }

    $this->picture->draw();
}

/** @return array{Rect, Rect, Rect} the regions of the text, the column edge and the refusal */
private function regions(): array
{
    $width = max(30.0, $this->extent[0] - 32.0);

    return [
        new Rect(16.0, 16.0, $width * 0.4, 56.0),
        new Rect(16.0 + $width * 0.55, 16.0, 10.0, 56.0),
        new Rect(16.0 + $width * 0.7, 16.0, $width * 0.3, 56.0),
    ];
}

private function label(int $index): Rect
{
    $width = max(30.0, $this->extent[0] - 32.0) / count($this->names);

    return new Rect(16.0 + $index * $width, 92.0, $width - 12.0, 24.0);
}

private function list(): Rect
{
    return new Rect(16.0, 136.0, max(30.0, $this->extent[0] - 32.0) * 0.5, max(1.0, $this->extent[1] - 152.0));
}

/** @return array<int, float> the rows of the list that show, each with where its top is */
private function rows(): array
{
    // Whole points, so that each row ends exactly where the next begins and no two tooltips overlap.
    $offset = round($this->offset);
    $list = $this->list();
    $first = (int) floor($offset / $this->rowHeight);
    $last = min(199, (int) floor(($offset + $list->height) / $this->rowHeight));
    $rows = [];

    for ($row = $first; $row <= $last; $row++) {
        $rows[$row] = $list->y + $row * $this->rowHeight - $offset;
    }

    return $rows;
}

private function row(int $row): string
{
    return 'Row '.($row + 1).' of the list, with more to say than there is room for in its column of the canvas';
}

private function at(float $x, float $y): string
{
    $outside = ($x < 0.0) || ($y < 0.0) || ($x > $this->extent[0]) || ($y > $this->extent[1]);

    return sprintf('at %.1f, %.1f%s', $x, $y, $outside ? ' (outside the canvas)' : '');
}

private function with(Modifiers $modifiers): string
{
    $held = array_keys(array_filter(get_object_vars($modifiers)));

    return $held === [] ? '' : ', with '.implode(' and ', $held);
}

private function picture(CommandBuffer $buffer, float $width, float $height): void
{
    $buffer->paint(0xFFFFFFFF);
    [$text, $edge, $refused] = $this->regions();
    $this->box($buffer, $text, 0xFFE5F0FF, 'Text');
    $this->box($buffer, $edge, 0xFF8E8E93, '');
    $this->write($buffer, 'Column edge', $edge->x - 90.0, 49.0, 80.0);
    $this->box($buffer, $refused, 0xFFFFE5E5, 'Not allowed');

    foreach ($this->names as $index => $name) {
        $this->box($buffer, $this->label($index), 0xFFF2F2F7, $name);
    }

    $list = $this->list();
    $buffer->save();
    $buffer->clipRect($list->x, $list->y, $list->width, $list->height);
    $buffer->fillRect($list->x, $list->y, $list->width, $list->height, 0xFFF2F2F7);

    foreach ($this->rows() as $row => $top) {
        $this->box($buffer, new Rect($list->x, $top, $list->width, $this->rowHeight), $row % 2 === 0 ? 0xFFF2F2F7 : 0xFFE5E5EA, $this->row($row));
    }

    $buffer->restore();
    $buffer->stroke($this->path($list), new Stroke(1.0), 0xFFC7C7CC);

    if (! is_null($this->dot)) {
        $buffer->fill((new PathBuilder())->ellipse($this->dot[0], $this->dot[1], 9.0, 9.0)->path(), 0xFFFF3B30);
    }
}

private function path(Rect $rect): Path
{
    return (new PathBuilder())->rect($rect->x, $rect->y, $rect->width, $rect->height)->path();
}

private function box(CommandBuffer $buffer, Rect $rect, int $color, string $text): void
{
    $buffer->fillRect($rect->x, $rect->y, $rect->width, $rect->height, $color);

    if ($text !== '') {
        $this->write($buffer, $text, $rect->x + 6.0, $rect->y + $rect->height / 2 + 5.0, $rect->width - 12.0);
    }
}

/** One line of text on its baseline, cut off with an ellipsis where it runs out of room. */
private function write(CommandBuffer $buffer, string $text, float $x, float $baseline, float $room): void
{
    $line = Text::line($text, 'code', 12.0);

    if (! is_null($line) && ($line->advance() > $room)) {
        // The font is fixed-pitch: every character is as wide as the next.
        $fits = max(0, (int) floor($room / ($line->advance() / mb_strlen($text))) - 1);
        $line = Text::line(mb_substr($text, 0, $fits).'…', 'code', 12.0);
    }

    if (! is_null($line)) {
        $buffer->glyphs($line, $x, $baseline, 0xFF1C1C1E);
    }
}
@endscript
