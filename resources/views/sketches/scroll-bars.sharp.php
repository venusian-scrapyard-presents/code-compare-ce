@template
<Column fill spacing="8" padding="16">
    <Row fill>
        <Canvas name="rows" :surface="$rows->surface" fill minSize="200 160" @attached="sizedRows" @resized="sizedRows" @scroll="wheeledRows" />
        <ScrollBar name="down" :maximum="$this->lastFirst()" :page="$seen" :value="$first" @change="movedRows" />
    </Row>
    <Label name="said" font="13">First visible row: {{ number_format((int) floor($first) + 1) }}. Bar: value {{ sprintf('%.2f', $first) }}, maximum {{ sprintf('%.2f', $this->lastFirst()) }}, page {{ sprintf('%.2f', $seen) }}</Label>
    <Button name="fewer" @click="toggle">{{ $total > 10 ? 'Keep ten rows' : 'Bring back ten thousand rows' }}</Button>
    <Canvas name="ruler" :surface="$ruler->surface" fill="horizontal" minSize="200 48" maxSize="0 48" @attached="sizedRuler" @resized="sizedRuler" @scroll="wheeledRuler" />
    <ScrollBar name="along" horizontal fill="horizontal" :maximum="$this->farthest()" :page="$width" :value="$along" @change="movedRuler" />
    <Row fill="horizontal" spacing="12" minSize="0 130" maxSize="0 130">
        <ScrollView name="left" fill :position="$left" @scroll="leftScrolled">
            @foreach ($lines as $line)
            <Label :key="$line">Left, line {{ $line }}</Label>
            @endforeach
        </ScrollView>
        <ScrollView name="right" fill :position="$right" @scroll="rightScrolled">
            @foreach ($lines as $line)
            <Label :key="$line">Right, line {{ $line }}</Label>
            @endforeach
        </ScrollView>
    </Row>
</Column>
@endtemplate

@script
use App\Runner\Sketches\Drawing\CanvasPicture;
use Surface\Fonts\Text;
use Surface\Drawing\CommandBuffer;
use Surface\Toolkits\UI\ScrollPosition;
use Surface\Contracts\Input\Modifiers;

public ?CanvasPicture $rows = null;

public ?CanvasPicture $ruler = null;

public ?ScrollPosition $left = null;

public ?ScrollPosition $right = null;

/** How many rows there are. */
public int $total = 10000;

/** The row at the top of the canvas, counted from 0, with how much of it is scrolled away. */
public float $first = 0.0;

/** How many rows the canvas shows at once. */
public float $seen = 0.0;

public float $rowHeight = 22.0;

/** How far along the ruler is scrolled, how much of it shows and how long it is, in points. */
public float $along = 0.0;

public float $width = 0.0;

public float $length = 4000.0;

/** @var list<int> */
public array $lines = [];

public function mounted(): void
{
    parent::mounted();

    $this->rows = new CanvasPicture('sketch.scroll-bars.rows', $this->drawRows(...));
    $this->ruler = new CanvasPicture('sketch.scroll-bars.ruler', $this->drawRuler(...));
    $this->left = new ScrollPosition();
    $this->right = new ScrollPosition();
    $this->lines = range(1, 60);
}

/** The greatest first row: with it, the last row is at the bottom. */
public function lastFirst(): float
{
    return max(0.0, $this->total - $this->seen);
}

public function farthest(): float
{
    return max(0.0, $this->length - $this->width);
}

public function sizedRows(int $width, int $height, float $scale): void
{
    $this->seen = $height / $scale / $this->rowHeight;
    $this->movedRows($this->first);
}

public function movedRows(float $first): void
{
    $this->first = min($this->lastFirst(), max(0.0, $first));
    $this->rows->draw();
}

public function wheeledRows(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): void
{
    $this->movedRows($this->first - ($precise ? $dy / $this->rowHeight : $dy));
}

public function toggle(): void
{
    $this->total = $this->total > 10 ? 10 : 10000;
    $this->movedRows($this->first);
}

public function sizedRuler(int $width, int $height, float $scale): void
{
    $this->width = $width / $scale;
    $this->movedRuler($this->along);
}

public function movedRuler(float $along): void
{
    $this->along = min($this->farthest(), max(0.0, $along));
    $this->ruler->draw();
}

/** A touchpad gives a distance across; a plain wheel gives only one down, which moves the ruler too. */
public function wheeledRuler(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): void
{
    $distance = $dx === 0.0 ? -$dy : $dx;
    $this->movedRuler($this->along + $distance * ($precise ? 1.0 : 20.0));
}

public function leftScrolled(int $x, int $y): void
{
    $this->right->scrollTo($x, $y);
}

public function rightScrolled(int $x, int $y): void
{
    $this->left->scrollTo($x, $y);
}

/** Only the rows that show are drawn, however many there are. */
private function drawRows(CommandBuffer $buffer, float $width, float $height): void
{
    $buffer->paint(0xFFFFFFFF);
    $last = min($this->total - 1, (int) floor($this->first + $height / $this->rowHeight));

    for ($row = (int) floor($this->first); $row <= $last; $row++) {
        $top = ($row - $this->first) * $this->rowHeight;
        $buffer->fillRect(0.0, $top, $width, $this->rowHeight, $row % 2 === 0 ? 0xFFFFFFFF : 0xFFF2F2F7);
        $this->write($buffer, 'Row '.number_format($row + 1), 10.0, $top + 15.0);
    }
}

private function drawRuler(CommandBuffer $buffer, float $width, float $height): void
{
    $buffer->paint(0xFFF2F2F7);

    for ($mark = (int) floor($this->along / 100.0); $mark * 100.0 <= min($this->length, $this->along + $width); $mark++) {
        $at = $mark * 100.0 - $this->along;
        $buffer->fillRect($at, 0.0, 1.0, $height, 0xFF8E8E93);
        $this->write($buffer, (string) ($mark * 100), $at + 5.0, 28.0);
    }
}

private function write(CommandBuffer $buffer, string $text, float $x, float $baseline): void
{
    $line = Text::line($text, 'code', 12.0);

    if (! is_null($line)) {
        $buffer->glyphs($line, $x, $baseline, 0xFF1C1C1E);
    }
}
@endscript
