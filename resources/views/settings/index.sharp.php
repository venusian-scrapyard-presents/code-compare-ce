@template
{{-- The app's settings: their sections in a sidebar, and beside it what is in the chosen one. A choice holds as
     soon as it is made. --}}
<Row name="settings" fill>
    <Column name="sections" fill="vertical" minSize="220 0" maxSize="220 0" padding="20 12 12 12" spacing="4" :background="$this->color('home-panel')">
        @foreach ($this->sections() as $key => $title)
        <Row :key="$key" :name="'section-'.$key" padding="8 8" cornerRadius="8" :background="$this->section === $key ? $this->color('home-chosen') : null">
            <Button :name="'section-open-'.$key" style="link" font="15 medium" textAlign="left" :color="$this->color('text')" @click="fn () => $this->show($key)">{{ $title }}</Button>
            <Spacer />
        </Row>
        @endforeach
        <Spacer />
    </Column>
    @if ($this->section === 'saving')
    <Column key="saving" name="saving" fill padding="20 24" spacing="14" :background="$this->color('home')">
        <Label name="title" fill="horizontal" font="17 bold" :color="$this->color('text')">Saving</Label>
        <Column name="backups" fill="horizontal" spacing="2">
            <Checkbox name="keep-backups" :checked="$this->keepsBackups()" @change="keepBackups">Keep a backup of a file before saving over it</Checkbox>
            <Label name="backups-folder" fill="horizontal" font="12" wrap margin="0 0 0 20" :color="$this->color('message')">{{ $this->backupsFolder() }}</Label>
        </Column>
        <Spacer />
    </Column>
    @else
    <Column key="appearance" name="appearance" fill padding="20 24" spacing="14" :background="$this->color('home')">
        <Label name="title" fill="horizontal" font="17 bold" :color="$this->color('text')">Appearance</Label>
        <RadioGroup name="choices" :options="$this->choices()" :selected="$this->place()" @change="choose" />
        <Spacer />
    </Column>
    @endif
</Row>
@endtemplate

@script
use App\Drawing\Palette;
use App\Window\WindowLook;
use App\Sessions\AppearanceChoice;
use App\Sessions\AppSettings;
use App\Text\Saving\Backups;

/** The section that is shown. */
public string $section = 'appearance';

public function mounted(): void
{
    if (! $this->wasMounted()) {
        Palette::configured()->onChange($this, static fn (object $view) => $view->refresh());
    }

    parent::mounted();
}

/** @return array<string, string> What each section is called, by its key, in the order of the sidebar. */
public function sections(): array
{
    return ['appearance' => 'Appearance', 'saving' => 'Saving'];
}

public function show(string $section): void
{
    $this->section = $section;
}

public function color(string $name): string
{
    return config("colors.{$name}");
}

/** @return list<string> */
public function choices(): array
{
    return array_map(fn (AppearanceChoice $choice) => $choice->title(), AppearanceChoice::cases());
}

public function place(): int
{
    return (int) array_search(app(AppSettings::class)->appearance(), AppearanceChoice::cases(), true);
}

public function choose(int $place): void
{
    app(WindowLook::class)->choose(AppearanceChoice::cases()[$place]);
}

/** Whether a backup of a file is kept before a save replaces it. */
public function keepsBackups(): bool
{
    return app(AppSettings::class)->keepsBackups();
}

/** It holds from the next save on. */
public function keepBackups(bool $keeps): void
{
    app(AppSettings::class)->rememberKeepsBackups($keeps);
}

/** The folder the backups are kept in. */
public function backupsFolder(): string
{
    return app(Backups::class)->folder;
}
@endscript
