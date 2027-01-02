@template
{{-- Home: the remembered comparisons on the left, and on the right where a comparison starts, by a
     drop anywhere on it or by a button. What was chosen, refused or asked is the tab's. --}}
<Column name="home" fill :background="$this->color('home')"
    @drop="dropped" @dragEnter="fn () => $this->hovered(true)" @dragLeave="fn () => $this->hovered(false)">
    <SplitView name="split" fill :position="$this->share()" @change="moved">
        <Column name="panel" fill minSize="140 0" padding="20 12 12 12" spacing="8" :background="$this->color('home-panel')">
            <Label fill="horizontal" font="13 bold" :color="$this->color('text')">Sessions</Label>
            @if ($this->rows())
            <ScrollView name="sessions" :key="$this->listKey()" fill horizontal vertical :position="$this->position()" @scroll="scrolled" @resized="listResized">
                <Column name="list" :spacing="$this->list()->spacing">
                    @foreach ($this->rows() as $number => $row)
                    <Row :key="$row->id" :name="'session-'.$number" padding="0 8" :minSize="[0, $this->list()->height]" cornerRadius="8" :background="$this->isChosen($row->id) ? $this->color('home-chosen') : null">
                        <Button :name="'session-open-'.$number" style="link" font="13 medium" textAlign="left" align="start center" :color="$this->color('text')" :tooltip="$this->placesOf($row->id)" @click="fn () => $this->click($row->id)">{{ $row->title }}</Button>
                    </Row>
                    @endforeach
                </Column>
            </ScrollView>
            @else
            <Label name="no-sessions" key="no-sessions" fill="horizontal" font="12" wrap :color="$this->color('message')">Folders and files you compare are listed here.</Label>
            <Spacer key="rest" />
            @endif
        </Column>
        <Column name="main" fill padding="24" spacing="16">
            @foreach ($this->recoveryNotices() as $number => $sentence)
            <Label :name="'recovery-notice-'.$number" :key="'recovery-notice-'.$number" fill="horizontal" font="13" wrap :color="$this->color('result-failed')">{{ $sentence }}</Label>
            @endforeach
            @if ($this->recovered())
            <Column name="recovered" key="recovered" fill="horizontal" padding="16" spacing="12" cornerRadius="8" :background="$this->color('window')" :border="'1 '.$this->color('header-line')">
                <Label name="recovered-title" fill="horizontal" font="15 bold" :color="$this->color('text')">{{ $this->recoveredTitle() }}</Label>
                <Label name="recovered-about" fill="horizontal" font="13" wrap :color="$this->color('message')">The app ended before it was saved. Opening it changes no file until you save.</Label>
                @foreach ($this->recovered() as $number => $lost)
                <Row :name="'recovered-'.$number" :key="$lost->key()" fill="horizontal" spacing="8">
                    <Column fill="horizontal" spacing="2">
                        <Label :name="'recovered-name-'.$number" fill="horizontal" font="13 bold" truncate :color="$this->color('text')">{{ $this->recoveredName($lost) }}</Label>
                        <Label :name="'recovered-place-'.$number" fill="horizontal" font="12" wrap :color="$this->color('message')">{{ $this->recoveredPlace($lost) }}</Label>
                        <Label :name="'recovered-time-'.$number" fill="horizontal" font="12" truncate :color="$this->color('message')">{{ $this->recoveredTime($lost) }}</Label>
                    </Column>
                    <Button :name="'recovered-open-'.$number" align="center" @click="fn () => $this->recovery()->open($lost)">Open</Button>
                    <Button :name="'recovered-discard-'.$number" align="center" @click="fn () => $this->recovery()->discard($lost)">Discard…</Button>
                </Row>
                @endforeach
                @if ($this->moreRecovered() > 0)
                <Label name="recovered-more" key="recovered-more" fill="horizontal" font="12" :color="$this->color('message')">{{ $this->moreRecovered() }} more will be shown after these.</Label>
                @endif
            </Column>
            @endif
            @if (! is_null($this->missing()))
            <Column name="missing" key="missing" fill="horizontal" padding="16" spacing="10" cornerRadius="8" :background="$this->color('window')" :border="'1 '.$this->color('header-line')">
                <Label fill="horizontal" font="15 bold" :color="$this->color('text')">Folder not available</Label>
                <Label name="reason" fill="horizontal" font="13" wrap :color="$this->color('text')">{{ $this->missing()->reason->value }}</Label>
                <TextInput name="missing-path" fill="horizontal" :value="$this->typed ?? $this->missing()->path()" placeholder="Folder" @change="type" @submit="retry" @cancel="cancel" />
                <Row spacing="8">
                    <Button name="retry" @click="fn () => $this->retry($this->typed ?? $this->missing()->path())">Retry</Button>
                    <Button name="cancel" @click="cancel">Cancel</Button>
                </Row>
            </Column>
            @endif
            <Overlay name="drop-zone" key="drop-zone" fill minSize="0 160" cornerRadius="12" :background="$this->color($this->hovering ? 'drop' : 'home-well')" :border="'2 '.$this->color($this->hovering ? 'folder-outline' : 'header-line')">
                <Column name="begin" align="center center" spacing="12">
                    <Label align="center" textAlign="center" font="20" :color="$this->color('text')">Drop two folders or two files to compare them</Label>
                    <Label align="center" textAlign="center" font="13" :color="$this->color('message')">or begin with an empty comparison</Label>
                    <Row name="kinds" align="center" spacing="12">
                        <Button name="folder-compare" @click="run('home.folder-compare')">Folder Compare</Button>
                        <Button name="text-compare" @click="run('home.text-compare')">Text Compare</Button>
                    </Row>
                </Column>
            </Overlay>
            <Row key="notice-row" fill="horizontal" :visible="! is_null($this->home()->notice)">
                <Label name="notice" fill="horizontal" font="13" wrap :color="$this->color('result-failed')">{{ $this->home()->notice ?? '' }}</Label>
            </Row>
            @if (! is_null($this->shown()))
            <Row name="summary" key="summary" fill="horizontal" spacing="16">
                <Column fill="horizontal" spacing="4">
                    <Label name="session-name" fill="horizontal" font="15 bold" truncate :color="$this->color('text')">{{ $this->shown()->title() }}</Label>
                    <Label name="session-left" fill="horizontal" font="12" truncate :color="$this->color('message')">{{ $this->shown()->left }}</Label>
                    <Label name="session-right" fill="horizontal" font="12" truncate :color="$this->color('message')">{{ $this->shown()->right }}</Label>
                </Column>
                <Button name="open" align="center" :role="is_null($this->missing()) ? 'default' : 'normal'" :enabled="is_null($this->missing())" @click="run('home.open-session')">Open</Button>
            </Row>
            @endif
        </Column>
    </SplitView>
</Column>
@endtemplate

@script
use App\Commands\Registry;
use App\Drawing\Format;
use App\Sessions\AppSettings;
use App\Sessions\Session;
use App\Text\Recovery\LostComparison;
use App\Text\Side;
use App\Views\ListRows;
use App\Workspace\Home;
use App\Workspace\HomeBrowser;
use App\Workspace\MissingFolder;
use App\Workspace\Recovery;
use App\Workspace\Tab as WorkspaceTab;
use App\Workspace\Workspace;
use Surface\Contracts\Toolkits\UI\ListRow;
use Surface\Toolkits\UI\ScrollPosition;

/** The tab it shows, which holds home. */
public ?WorkspaceTab $tab = null;

/** Whether files are being dragged over it. */
private bool $hovering = false;

/** The path in the question's field, once it was edited. */
private ?string $typed = null;

/** Where the divider is, once it was moved in this view. */
private ?float $share = null;

private ?Format $format = null;

private ?ListRows $list = null;

private ?ScrollPosition $position = null;

/** The height of what is seen of the list. */
private int $seen = 0;

/** The session that was chosen when the list was last in place for it. */
private ?string $inPlaceFor = null;

public function home(): Home
{
    return $this->tab->content;
}

public function missing(): ?MissingFolder
{
    return $this->home()->missing;
}

public function shown(): ?Session
{
    return $this->browser()->shown();
}

public function browser(): HomeBrowser
{
    return new HomeBrowser(app(Workspace::class), $this->tab);
}

// Unsaved text of an earlier run

public function recovery(): Recovery
{
    return app(Recovery::class);
}

/** @return list<LostComparison> The first few, so that home keeps room for the rest. */
public function recovered(): array
{
    return array_slice($this->recovery()->offers(), 0, 4);
}

public function moreRecovered(): int
{
    return count($this->recovery()->offers()) - count($this->recovered());
}

/** @return list<string> */
public function recoveryNotices(): array
{
    return $this->recovery()->notices();
}

public function recoveredTitle(): string
{
    $files = array_sum(array_map(fn (LostComparison $lost) => count($lost->records), $this->recovery()->offers()));

    return 'Unsaved text of '.($files === 1 ? '1 file' : "{$files} files").' was kept';
}

/** The file with recovered text, or both when both sides have some. */
public function recoveredName(LostComparison $lost): string
{
    return implode(' and ', array_unique(array_map(fn (Side $side) => $this->recovery()->nameOf($lost, $side), $this->recovery()->sidesOf($lost))));
}

public function recoveredPlace(LostComparison $lost): string
{
    return implode("\n", array_map(
        fn (Side $side) => ($side === Side::LEFT ? 'Left, ' : 'Right, ').($lost->path($side) === '' ? 'not saved anywhere yet' : 'in '.dirname($lost->path($side))),
        $this->recovery()->sidesOf($lost),
    ));
}

public function recoveredTime(LostComparison $lost): string
{
    return 'Kept: '.($this->format ??= app(Format::class))->time($lost->writtenAt());
}

/** @return list<ListRow> */
public function rows(): array
{
    return array_map(fn (Session $session) => new ListRow($session->key(), $session->title()), app(Workspace::class)->recent());
}

/** Other sessions, or the same in another order, are another list, in which nothing is chosen yet. */
public function listKey(): string
{
    return 'sessions-'.sha1(implode(' ', array_column($this->rows(), 'id')));
}

/** Whether a session is the one that was clicked, which the next click on it opens. */
public function isChosen(string $key): bool
{
    return $this->home()->chosen === $key;
}

/** The rows of the list, which are all of one height. */
public function list(): ListRows
{
    return $this->list ??= new ListRows(height: 28, spacing: 2);
}

/** Where the list is scrolled to. A session that was chosen with the keys is brought into view. */
public function position(): ScrollPosition
{
    $this->position ??= new ScrollPosition;
    $chosen = $this->home()->chosen;

    if ($chosen !== $this->inPlaceFor) {
        $this->inPlaceFor = $chosen;
        $place = array_find_key($this->rows(), fn (ListRow $row) => $row->id === $chosen);
        [$across, $top] = $this->position->offset();
        $down = is_null($place) ? null : $this->list()->reveal($place, $top, $this->seen);

        if (! is_null($down)) {
            $this->position->scrollTo($across, $down);
        }
    }

    return $this->position;
}

public function listResized(int $width, int $height): void
{
    $this->seen = $height;
}

public function scrolled(int $across, int $down, int $width, int $height): void
{
    $this->seen = $height;
}

/** A row that is clicked stays under the pointer, where the second click of a double-click finds it. */
public function click(string $key): void
{
    $this->inPlaceFor = $key;
    $this->browser()->choose($key);
}

/** The two whole paths of a session, which its name in the list is short for. */
public function placesOf(string $key): string
{
    $session = array_find(app(Workspace::class)->recent(), fn (Session $session) => $session->key() === $key);

    return is_null($session) ? '' : "{$session->left}\n{$session->right}";
}

/** How much of the width the list has: as the user left the divider. */
public function share(): float
{
    return $this->share ??= app(AppSettings::class)->homePanelShare();
}

/** The divider was moved, by the user or with the window. What the user chose is remembered. */
public function moved(float $share): void
{
    if (abs($share - $this->share()) >= 0.005) {
        $this->share = $share;
        app(AppSettings::class)->rememberHomePanelShare($share);
    }
}

public function color(string $name): string
{
    return config("colors.{$name}");
}

public function run(string $command): void
{
    app(Registry::class)->run($command);
}

/** @param list<string> $paths */
public function dropped(array $paths): void
{
    [$this->hovering, $this->typed] = [false, null];
    $this->browser()->drop($paths);
}

public function hovered(bool $hovering): void
{
    $this->hovering = $hovering;
}

public function type(string $path): void
{
    $this->typed = $path;
}

public function retry(string $path): void
{
    $this->typed = null;
    $this->browser()->retry($path);
}

public function cancel(): void
{
    $this->typed = null;
    $this->browser()->cancel();
}
@endscript
