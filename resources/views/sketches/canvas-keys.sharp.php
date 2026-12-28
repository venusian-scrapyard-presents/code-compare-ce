@template
<Column fill spacing="10" padding="16">
    <TextInput :value="$field" placeholder="A text input: press Tab here to go to the canvas" fill="horizontal" @change="typed" />
    <Canvas name="stage" :surface="$picture->surface" fill focusable :takesTab="$takesTab" :focus="$keyboard"
        @attached="draw" @resized="draw" @focus="gained" @blur="lost"
        @keyPress="pressed" @keyRelease="released" @text="entered" @command="commanded" />
    <Button @click="focusCanvas">Give the canvas the focus</Button>
    <Checkbox label="The canvas takes Tab" :checked="$takesTab" @change="takeTab" />
    <Label font="13">Canvas focus: {{ $hasFocus ? 'yes' : 'no' }}</Label>
    <Label font="13">Last key pressed: {{ $lastPress }}</Label>
    <Label font="13">Last key released: {{ $lastRelease }}</Label>
    <Label font="13">Text so far: {{ $text === '' ? 'none' : $text }} ({{ mb_strlen($text) }} characters)</Label>
    <Label font="13">Last command: {{ $lastCommand }}</Label>
</Column>
@endtemplate

@script
use App\Runner\Sketches\Drawing\CanvasPicture;
use Surface\Fonts\Text;
use Surface\Drawing\PathBuilder;
use Surface\Drawing\CommandBuffer;
use Surface\Toolkits\UI\KeyboardFocus;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Contracts\Toolkits\UI\TextCommand;

public ?CanvasPicture $picture = null;

public ?KeyboardFocus $keyboard = null;

public string $field = '';

public bool $takesTab = false;

public bool $hasFocus = false;

public string $lastPress = 'none';

public string $lastRelease = 'none';

public string $text = '';

public string $lastCommand = 'none';

public function mounted(): void
{
    parent::mounted();

    $this->picture = new CanvasPicture('sketch.canvas-keys', $this->picture(...));
    $this->keyboard = new KeyboardFocus();
}

public function typed(string $value): void
{
    $this->field = $value;
}

public function takeTab(bool $on): void
{
    $this->takesTab = $on;
}

public function focusCanvas(): void
{
    $this->keyboard->take();
}

public function draw(): void
{
    $this->picture->draw();
}

public function gained(): void
{
    $this->hasFocus = true;
    $this->picture->draw();
}

public function lost(): void
{
    $this->hasFocus = false;
    $this->picture->draw();
}

public function pressed(Key $key, Modifiers $modifiers, bool $repeat): void
{
    $this->lastPress = $this->named($key, $modifiers).($repeat ? ', repeat' : '');
}

public function released(Key $key, Modifiers $modifiers): void
{
    $this->lastRelease = $this->named($key, $modifiers);
}

public function entered(string $text): void
{
    $this->text .= $text;
    $this->picture->draw();
}

/** Names every command; the only one this line of text obeys is deleting backwards. */
public function commanded(TextCommand $command, ?TextMotion $motion): void
{
    $this->lastCommand = $command->value.(is_null($motion) ? '' : " {$motion->value}");

    if (($command === TextCommand::DELETE) && ($motion === TextMotion::BACKWARD)) {
        $this->text = mb_substr($this->text, 0, -1);
        $this->picture->draw();
    }
}

private function named(Key $key, Modifiers $modifiers): string
{
    $held = array_keys(array_filter(get_object_vars($modifiers)));

    return $key->value.($held === [] ? '' : ' with '.implode(' and ', $held));
}

/** The text on a sheet whose border says whether the canvas has the focus, with a caret while it has. */
private function picture(CommandBuffer $buffer, float $width, float $height): void
{
    $border = $this->hasFocus ? 3.0 : 1.0;
    $buffer->paint($this->hasFocus ? 0xFF0A84FF : 0xFF8E8E93);
    $buffer->fill((new PathBuilder())->rect($border, $border, $width - 2 * $border, $height - 2 * $border)->path(), 0xFFFFFFFF);

    $line = $this->text === '' ? null : Text::line($this->text, 'code', 18.0);
    $end = 16.0 + ($line?->advance() ?? 0.0);

    if (! is_null($line)) {
        $buffer->glyphs($line, 16.0, 36.0, 0xFF1C1C1E);
    }

    if ($this->hasFocus) {
        $buffer->fill((new PathBuilder())->rect($end + 1.0, 18.0, 2.0, 24.0)->path(), 0xFF0A84FF);
    }
}
@endscript
