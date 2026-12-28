@template
{{-- The toolbar of a comparison, made of App\Commands\Toolbar. Buttons that do not fit beside each other go on
     another line. What a view puts in it stands before the buttons at the right end. --}}
<Row :name="$this->barName()" fill="horizontal" spacing="8" padding="3 8" :background="config('colors.bar')">
    <Flow name="buttons" fill="horizontal" spacing="1">
        @foreach ($this->buttons() as $button)
        <Row :key="$button->key" :name="$button->key">
            @if ($this->beginsSection($button))
            <Column key="line" name="line" align="center center" margin="0 5" :minSize="[1, $this->height() - 8]" :maxSize="[1, $this->height() - 8]" :background="config('colors.bar-line')" />
            @endif
            <Column key="ground" name="ground" :background="$this->ground($button)" :border="$this->edge($button)" cornerRadius="5" justify="end" :minSize="$this->size($button)" :maxSize="[0, $this->height()]">
                <Button name="button" style="borderless" iconPosition="above" :symbol="$this->symbol($button->symbol)" :font="$this->text()"
                    :color="$this->tint($button)" fill="horizontal" :minSize="[0, $this->height() - 6]" :maxSize="[0, $this->height() - 6]" :enabled="$button->isEnabled" :tooltip="$button->hint"
                    @click="fn () => $this->press($button->key)">{{ $button->label }}</Button>
            </Column>
            @if ($button->hasArrow)
            <Button key="arrow" name="arrow" style="borderless" :symbol="$this->symbol('menu')" font="8" :minSize="[14, $this->height()]" :maxSize="[14, $this->height()]"
                :enabled="$button->isEnabled" :tooltip="$button->hint" @click="fn () => $this->pressArrow($button->key)" />
            @endif
        </Row>
        @endforeach
    </Flow>
    <Children />
    @foreach ($this->trailing() as $button)
    <Column :key="$button->key" :name="$button->key" align="start start" justify="end" :minSize="$this->size($button)" :maxSize="[0, $this->height()]">
        <Button name="button" style="borderless" iconPosition="above" :symbol="$this->symbol($button->symbol)" :font="$this->text()"
            :color="$this->tint($button)" fill="horizontal" :minSize="[0, $this->height() - 6]" :maxSize="[0, $this->height() - 6]" :enabled="$button->isEnabled" :tooltip="$button->hint"
            @click="fn () => $this->press($button->key)">{{ $button->label }}</Button>
    </Column>
    @endforeach
</Row>
@endtemplate

@script
use App\Commands\BarButton;
use App\Commands\Toolbar;
use App\Window\CommandMenus;
use App\Workspace\Tab as WorkspaceTab;

/** The tab whose commands it has. */
public ?WorkspaceTab $tab = null;

/** @var array<string, true>|null The buttons that begin a section, as buttons() last made them. */
private ?array $firsts = null;

/** Every tab has a bar, and a menu is opened by the path of its button. */
public function barName(): string
{
    return "bar-{$this->tab->id}";
}

/**
 * Every button from the left, as it is now. Making them asks each command whether it is enabled, which on a
 * large selection takes time, so a render makes them here once and beginsSection() goes by that.
 *
 * @return list<BarButton>
 */
public function buttons(): array
{
    $sections = $this->sections();
    $this->firsts = array_fill_keys(array_map(fn (array $section) => $section[0]->key, array_slice($sections, 1)), true);

    return array_merge(...$sections);
}

/** @return list<BarButton> */
public function trailing(): array
{
    return app(Toolbar::class)->trailing($this->tab->kind());
}

/** Whether a line stands before a button, to part it from the section on its left. */
public function beginsSection(BarButton $button): bool
{
    if (is_null($this->firsts)) {
        $this->buttons();
    }

    return isset($this->firsts[$button->key]);
}

/** The toolkit's icon, or null when it has none: the button is then its label alone. */
public function symbol(string $name): ?string
{
    return config("toolkit.symbols.{$name}");
}

public function height(): int
{
    return config('toolkit.toolbar.height');
}

public function text(): string
{
    return (string) config('toolkit.toolbar.text');
}

/** @return array{int, int} The button whose label changes is as wide as its widest, so that the others stay. */
public function size(BarButton $button): array
{
    return [config('toolkit.toolbar.width') + ($button->opensMenu && $button->hasArrow ? 8 : 0), $this->height()];
}

public function tint(BarButton $button): ?string
{
    return config("colors.symbol-{$button->symbol}");
}

public function ground(BarButton $button): ?string
{
    return $button->isPressed ? config('colors.button-on') : null;
}

public function edge(BarButton $button): ?string
{
    return $button->isPressed ? '1 '.config('colors.button-on-line') : null;
}

public function press(string $key): void
{
    $button = $this->button($key);

    if ($button?->opensMenu) {
        $this->open($button);
    } elseif (! is_null($button)) {
        app(CommandMenus::class)->run($button->id);
    }
}

public function pressArrow(string $key): void
{
    $button = $this->button($key);

    if (! $button?->menu) {
        $this->press($key);
    } else {
        $this->open($button);
    }
}

/** Opens a button's menu under it. */
private function open(BarButton $button): void
{
    $menu = app(CommandMenus::class)->contextMenu($button->label, $button->menu);
    $this->contextMenu($menu, "{$this->barName()}.buttons.{$button->key}.ground", 0.0, $this->height() + 6.0);
}

/** The button as it is now, which what happened since the last render may have changed. */
private function button(string $key): ?BarButton
{
    return array_find([...$this->buttons(), ...$this->trailing()], fn (BarButton $button) => $button->key === $key);
}

/** @return list<list<BarButton>> */
private function sections(): array
{
    return app(Toolbar::class)->sections($this->tab->kind());
}
@endscript
