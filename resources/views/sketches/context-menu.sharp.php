@template
<Column fill spacing="10" padding="16">
    <Canvas name="stage" :surface="$picture->surface" fill @attached="sized" @resized="sized" @press="pressed" />
    <Label name="last" font="13">{{ $last }}</Label>
</Column>
@endtemplate

@script
use App\Runner\Sketches\Drawing\CanvasPicture;
use Surface\Fonts\Text;
use Surface\Drawing\CommandBuffer;
use Surface\Toolkits\Menus\Item;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Toggle as MenuToggle;
use Surface\Toolkits\Menus\Separator as MenuSeparator;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed;

public ?CanvasPicture $picture = null;

public string $last = 'Click a row with the secondary button.';

public float $rowHeight = 28.0;

/** The row a menu is open on, or null while none is. */
public ?int $open = null;

/** How many menus have been asked for. */
public int $asked = 0;

/** @var array<int, true> the rows that are marked */
public array $marked = [];

public function mounted(): void
{
    parent::mounted();

    $this->picture = new CanvasPicture('sketch.context-menu', $this->picture(...));
}

public function sized(int $width, int $height, float $scale): void
{
    $this->picture->draw();
}

public function pressed(float $x, float $y, PointerButton $button, int $clicks, Modifiers $modifiers): void
{
    if ($button !== PointerButton::RIGHT) {
        return;
    }

    $row = (int) floor($y / $this->rowHeight) + 1;
    $menu = Menu::make(
        'Row',
        Item::make("Open row {$row}", 'row.open'),
        Item::make('Not available', 'row.unavailable')->disabled(),
        MenuSeparator::make(),
        MenuToggle::make('Marked', 'row.marked', isset($this->marked[$row])),
    );

    $this->open = $row;
    $this->picture->draw();
    $asked = ++$this->asked;
    $this->contextMenu($menu, 'stage', $x, $y, fn (ContextMenuClosed $closed) => $this->closed($row, $asked, $closed));
}

private function closed(int $row, int $asked, ContextMenuClosed $closed): void
{
    // Closed by the next menu, it leaves lit the row that one is open on.
    if ($this->asked === $asked) {
        $this->open = null;
    }

    if ($closed->id === 'row.marked') {
        if ($closed->value) {
            $this->marked[$row] = true;
        } else {
            unset($this->marked[$row]);
        }
    }

    $this->last = match ($closed->id) {
        null => "The menu on row {$row} closed with nothing chosen.",
        'row.open' => "Chosen: Open row {$row}.",
        'row.marked' => "Chosen: Marked. Row {$row} is ".($closed->value ? 'marked' : 'no longer marked').'.',
        default => "Chosen: {$closed->id} on row {$row}.",
    };

    $this->picture->draw();
    $this->refresh();
}

private function picture(CommandBuffer $buffer, float $width, float $height): void
{
    $buffer->paint(0xFFFFFFFF);

    for ($row = 1; ($row - 1) * $this->rowHeight < $height; $row++) {
        $top = ($row - 1) * $this->rowHeight;
        $color = match (true) {
            $row === $this->open => 0xFFCCE0FF,
            $row % 2 === 0 => 0xFFF2F2F7,
            default => 0xFFFFFFFF,
        };
        $buffer->fillRect(0.0, $top, $width, $this->rowHeight, $color);

        if (isset($this->marked[$row])) {
            $buffer->fillRect(0.0, $top, 5.0, $this->rowHeight, 0xFFFF9500);
        }

        $line = Text::line("Row {$row}", 'code', 13.0);

        if (! is_null($line)) {
            $buffer->glyphs($line, 16.0, $top + $this->rowHeight / 2 + 5.0, 0xFF1C1C1E);
        }
    }
}
@endscript
