@template
{{-- A folder comparison: the toolbar, the two paths, the rows of both sides on one canvas with one scroll bar,
     and the status bar. What it shows is the tab's; it keeps only what the pointer is doing. --}}
<Column :name="$this->viewName()" fill>
    <CommandBar key="bar" :tab="$tab">
        <Row key="filter" name="filter" align="start start" spacing="4" padding="9 0 0 0">
            <Label name="filter-label" font="11" margin="3 0 0 0">Filters:</Label>
            <TextInput name="names" minSize="120 0" maxSize="120 0" :value="$this->filterText()" @change="typeFilter" @submit="acceptFilter" @cancel="leaveField" @blur="restoreFilter"
                tooltip="Masks of files, and of folders with a / after them, parted by ; and with a - before what is left out. The Finder's .DS_Store files are left out unless they are named." />
            <Button name="names-arrow" style="borderless" align="start center" :symbol="config('toolkit.symbols.menu')" font="8" minSize="14 22" tooltip="Choose a filter that was used before" @click="openFilters" />
        </Row>
    </CommandBar>
    <Row fill="horizontal" homogeneous :spacing="(int) $this->layout()->gutterWidth" :padding="[4, 4 + config('toolkit.scroll-bar'), 4, 4]">
        @foreach ($this->sides() as $side)
        <TextInput :key="$side->name" :name="$this->fieldName($side)" fill="horizontal" :value="$this->typedPath($side)" placeholder="Folder"
            @change="fn (string $path) => $this->typePath($side, $path)" @submit="fn (string $path) => $this->acceptPath($side, $path)"
            @cancel="leaveField" @blur="fn () => $this->restorePath($side)"
            @drop="fn (array $paths) => $this->dropped($side, $paths)" @dragEnter="fn () => $this->hovered($side)" @dragLeave="fn () => $this->hovered(null)" />
        @endforeach
    </Row>
    <Row name="panes" fill>
        <Canvas name="rows" :surface="$this->sheet()->surface" fill minSize="300 120" focusable :focus="$this->keyboard()"
            :cursors="$this->cursors()" :tooltips="$this->tooltips()"
            @attached="attached" @resized="resized" @focus="focused" @blur="blurred"
            @press="pressed" @move="moved" @release="released" @scroll="scrolled"
            @text="typed" @command="commanded"
            @drop="fn (array $paths, float $x) => $this->dropped($this->layout()->nearerSide($x), $paths)"
            @dragEnter="fn (float $x) => $this->hovered($this->layout()->nearerSide($x))"
            @dragMove="fn (float $x) => $this->hovered($this->layout()->nearerSide($x))"
            @dragLeave="fn () => $this->hovered(null)" />
        <ScrollBar name="down" :maximum="$this->comparison()->viewport->last()" :page="$this->comparison()->viewport->seen" :value="$this->comparison()->viewport->top" @change="scrollTo" />
    </Row>
    <Row fill="horizontal" padding="4 8" :visible="! is_null($this->comparison()->notice)">
        <Label name="notice" fill="horizontal" font="12" truncate>{{ $this->comparison()->notice ?? '' }}</Label>
    </Row>
    @foreach ($this->comparison()->runs as $place => $run)
    <Row :key="'run-'.spl_object_id($run)" :name="'run-'.$place" fill="horizontal" spacing="10" padding="4 8">
        @if (! $run->isOver())
        <ProgressBar key="bar" name="bar" :fraction="$run->fraction()" minSize="180 0" maxSize="180 0" align="start center" />
        @endif
        <Label key="line" name="line" fill="horizontal" font="12" truncate align="start center">{{ $run->line() }}</Label>
        @if ($run->remaining() !== '')
        <Label key="remaining" name="remaining" font="12" align="end center">{{ $run->remaining() }}</Label>
        @endif
        @if ($run->errors() !== '')
        <Button key="errors" name="errors" align="end center" :tooltip="$run->problems(1)[0]" @click="fn () => $this->tellProblems($run)">{{ $run->errors() }}</Button>
        @endif
        @if (! $run->isOver())
        <Button key="stop" name="stop" align="end center" @click="fn () => $run->stop()">Stop</Button>
        @endif
    </Row>
    @endforeach
    <Row name="status" fill="horizontal" homogeneous :spacing="(int) $this->layout()->gutterWidth" :padding="[3, 8 + config('toolkit.scroll-bar'), 4, 8]">
        @foreach ($this->status() as $place => $text)
        <Label :key="$place" fill="horizontal" font="12" truncate>{{ $text }}</Label>
        @endforeach
    </Row>
</Column>
@endtemplate

@script
use App\Commands\FolderCommands;
use App\Commands\Registry;
use App\Drawing\Drawing;
use App\Drawing\FolderLayout;
use App\Drawing\FolderPainter;
use App\Drawing\FolderScene;
use App\Drawing\Format;
use App\Drawing\Lettering;
use App\Drawing\Palette;
use App\Drawing\Part;
use App\Drawing\Place;
use App\Drawing\Sheet;
use App\Folders\Side;
use App\Window\CommandMenus;
use App\Sessions\Columns;
use App\Sessions\Session;
use App\Sessions\Sessions;
use App\Views\FolderKeys;
use App\Views\KeyEffect;
use App\Views\Later;
use App\Workspace\Alterations;
use App\Workspace\Change;
use App\Workspace\ContentCompare;
use App\Workspace\Deletions;
use App\Workspace\FolderBrowser;
use App\Workspace\FolderComparison;
use App\Workspace\FolderReader;
use App\Workspace\FolderTransfers;
use App\Workspace\Hearing;
use App\Workspace\Question;
use App\Workspace\Questions;
use App\Workspace\ShownRun;
use App\Workspace\Synchronizations;
use App\Workspace\Tab as WorkspaceTab;
use App\Workspace\Transfers;
use App\Workspace\Workspace;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\CanvasTooltip;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Toggle as MenuToggle;
use Surface\Toolkits\UI\KeyboardFocus;

/** The tab it shows, which holds a folder comparison. */
public ?WorkspaceTab $tab = null;

private ?Sheet $sheet = null;

private ?KeyboardFocus $keyboard = null;

private ?FolderBrowser $browser = null;

private ?FolderPainter $painter = null;

private ?Format $format = null;

/** The canvas's width and height in points. */
private float $width = 0.0;

private float $height = 0.0;

private bool $hasFocus = false;

/** Whether its tab was the active one when the workspace last changed. */
private bool $isActive = true;

/** Where the button went down, while it is held. */
private ?Place $grip = null;

/** Where across the canvas that was. */
private float $gripX = 0.0;

/** The columns as an edge is being dragged; the session has them once it is let go. */
private ?Columns $dragged = null;

/** The pane a dragged folder is over. */
private ?Side $dropSide = null;

/** @var array<int, string> What is in a path's field and has not been accepted, by side. */
private array $typing = [];

/** What is in the field of the name filter and has not been accepted. */
private ?string $typedFilter = null;

/** @var list<string> */
private array $status = [''];

/** What it listens to while its tab shows the comparison: the workspace, and the progress of every kind of run. */
private ?Hearing $hearing = null;

private ?FolderKeys $keys = null;

/** What it has put off: the next render, the next count for the status bar, and the word that the selection has changed. */
private ?Later $later = null;

public function comparison(): FolderComparison
{
    return $this->tab->content;
}

public function sheet(): Sheet
{
    return $this->sheet ??= new Sheet($this->viewName(), $this->picture(...));
}

/** A name of its own for each tab: several folder comparisons can be open, each with its canvas and painter. */
public function viewName(): string
{
    return "folder-view-{$this->tab->id}";
}

public function keyboard(): KeyboardFocus
{
    return $this->keyboard ??= new KeyboardFocus;
}

/** @return list<Side> */
public function sides(): array
{
    return Side::cases();
}

public function layout(): FolderLayout
{
    return new FolderLayout($this->width, $this->height, $this->dragged ?? $this->comparison()->session->settings->columns, $this->comparison()->viewport->top);
}

/** @return list<CanvasCursor> */
public function cursors(): array
{
    return array_map(fn ($edge) => new CanvasCursor($edge, Cursor::RESIZE_HORIZONTAL), $this->layout()->edges());
}

/** @return list<CanvasTooltip> */
public function tooltips(): array
{
    return $this->height > 0.0 ? $this->scene()->tooltips($this->painter()->lettering) : [];
}

/** @return list<string> one text for each half of the status bar, or one for all of it */
public function status(): array
{
    $folder = app(FolderReader::class)->current($this->tab);

    return is_null($folder) ? $this->status : ["Scanning… {$folder}"];
}

// The canvas

public function attached(int $width, int $height, float $scale): void
{
    if (is_null($this->hearing)) {
        $this->hearing = new Hearing($this);
        $this->hearing->to(app(Workspace::class)->onChange(...), static fn (object $view, Change $change, WorkspaceTab $tab) => $view->heard($change, $tab));

        foreach ([ContentCompare::class, Transfers::class, Deletions::class, Alterations::class, FolderTransfers::class, Synchronizations::class] as $runs) {
            $this->hearing->to(app($runs)->onProgress(...), static fn (object $view, WorkspaceTab $tab) => $view->progressed($tab));
        }
    }

    app(FolderReader::class)->follow($this->tab);
    $this->keyboard()->take();
    $this->resized($width, $height, $scale);
    $this->countSoon();
}

public function resized(int $width, int $height, float $scale): void
{
    [$this->width, $this->height] = [$width / $scale, $height / $scale];
    $this->show();
}

public function focused(): void
{
    $this->hasFocus = $this->comparison()->hasKeyboard = true;
    $this->show();
    $this->selectionChanged();
}

/** What has the keyboard now may be a path, whose keys must not reach the rows through the menus. */
public function blurred(): void
{
    $this->hasFocus = $this->comparison()->hasKeyboard = false;
    $this->show();
    $this->selectionChanged();
}

public function pressed(float $x, float $y, PointerButton $button, int $clicks, Modifiers $modifiers): void
{
    $place = $this->layout()->at($x, $y);

    if ($button === PointerButton::RIGHT) {
        $this->openMenu($place, $x, $y);

        return;
    }

    if ($button !== PointerButton::LEFT) {
        return;
    }

    if (! is_null($this->comparison()->comparesNext) && $place->part === Part::ROWS) {
        $this->compareWith($place);

        return;
    }

    [$this->grip, $this->gripX] = [$place, $x];

    if ($place->part !== Part::ROWS) {
        return;
    }

    $row = $this->comparison()->tree?->visible($place->position, 1)[0] ?? null;

    // Command or Control begins a group beside what is selected.
    $adds = $modifiers->meta || $modifiers->control;

    if (is_null($row)) {
        $this->grip = null;

        // Below the last row a press with one of them held leaves the selection as it is.
        if (! $adds) {
            $this->browser()->clickNothing();
            $this->selectionChanged();
        }
    } elseif ($row->isFolder() && ! is_null($place->side) && ! is_null($row->entry($place->side)) && $this->layout()->isOnExpander($x, $place->side, $row->level)) {
        $this->grip = null;
        $this->browser()->toggle($row);
    } elseif ($clicks % 2 === 0 && ! $modifiers->shift && ! $adds) {
        // The second click opens what the first one selected.
        $this->grip = null;
        app(Registry::class)->run('folders.open-row');
    } else {
        $this->browser()->click($row, $place->side, $modifiers->shift, $adds);
        $this->selectionChanged();
    }
}

/** The second item of a comparison was clicked. Beside the rows nothing is, and it goes on waiting. */
private function compareWith(Place $place): void
{
    $row = $this->comparison()->tree->visible($place->position, 1)[0] ?? null;

    if (! is_null($row) && ! is_null($place->side)) {
        $this->browser()->compareNext($row, $place->side);
    }
}

/** @param list<PointerButton> $buttons */
public function moved(float $x, float $y, array $buttons, Modifiers $modifiers): void
{
    if (is_null($this->grip) || ! in_array(PointerButton::LEFT, $buttons, true)) {
        return;
    }

    if ($this->grip->part === Part::EDGE) {
        $settled = new FolderLayout($this->width, $this->height, $this->comparison()->session->settings->columns);
        $this->dragged = $settled->dragged($this->grip->column, $x - $this->gripX);
        $this->sheet()->draw();
    } elseif ($this->grip->part === Part::ROWS) {
        $this->browser()->swipe($this->layout()->at($x, $y)->position, $this->layout()->sideAt($x));
        $this->selectionChanged();
    }
}

public function released(float $x, float $y, PointerButton $button, int $clicks, Modifiers $modifiers): void
{
    if ($button !== PointerButton::LEFT || is_null($grip = $this->grip)) {
        return;
    }

    [$columns, $this->grip, $this->dragged] = [$this->dragged, null, null];
    $place = $this->layout()->at($x, $y);

    if ($grip->part === Part::EDGE && ! is_null($columns)) {
        $this->browser()->resizeColumns($columns);
    } elseif ($grip->part === Part::HEADER && $place->part === Part::HEADER && $place->column === $grip->column && $place->side === $grip->side) {
        $this->browser()->sortBy($grip->column, $grip->side);
    }
}

/** A wheel counts in lines and a touchpad in points. */
public function scrolled(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): void
{
    $this->scrollTo($this->comparison()->viewport->top - ($precise ? $dy / $this->layout()->rowHeight : $dy));
}

public function scrollTo(float $top): void
{
    $this->comparison()->viewport->scrollTo($top);
    $this->sheet()->draw();
}

/** Opens the row's menu, made of the commands, where it was clicked. */
private function openMenu(Place $place, float $x, float $y): void
{
    $row = $place->part === Part::ROWS ? $this->comparison()->tree?->visible($place->position, 1)[0] ?? null : null;

    if (is_null($row)) {
        return;
    }

    $this->browser()->clickForMenu($row, $place->side);
    $this->selectionChanged();
    $menu = app(CommandMenus::class)->contextMenu('Row', FolderCommands::contextMenu($this->comparison()));

    $this->contextMenu($menu, "{$this->viewName()}.panes.rows", $x, $y);
}

// The keyboard

public function commanded(TextCommand $command, ?TextMotion $motion): void
{
    if (is_null($this->comparison()->tree)) {
        return;
    }

    $this->keys ??= new FolderKeys($this->browser(), app(Registry::class));

    if ($this->keys->carryOut($command, $motion) === KeyEffect::MOVED) {
        $this->selectionChanged();
    }
}

public function typed(string $text): void
{
    $this->browser()->type($text, hrtime(true) / 1e9);
    $this->selectionChanged();
}

// The name filter

public function filterText(): string
{
    return $this->typedFilter ?? $this->comparison()->session->settings->filters->names->typed();
}

/** @return list<string> no filter, and those of the folder comparisons that are remembered */
public function filterChoices(): array
{
    return array_values(array_unique(['*.*', ...array_map(
        fn (Session $session) => $session->settings->filters->names->typed(),
        app(Sessions::class)->recent(),
    )]));
}

public function typeFilter(string $text): void
{
    $this->typedFilter = $text;
}

/** Return in the field, or a choice from its menu. The field then says the filter as it was understood, and the keyboard goes to the rows. */
public function acceptFilter(string $text): void
{
    $this->typedFilter = null;
    $this->browser()->filterNames($text);
    $this->keyboard()->take();
}

/** The field says which filter is on, so one that was not accepted leaves with the keyboard. */
public function restoreFilter(): void
{
    $this->typedFilter = null;
}

/** Opens the menu of the filters under the field. */
public function openFilters(): void
{
    $choices = $this->filterChoices();
    $on = $this->comparison()->session->settings->filters->names->typed();
    $items = array_map(fn (string $filter, int $place) => MenuToggle::make($filter, "name-filter.{$place}", $filter === $on), $choices, array_keys($choices));

    $this->contextMenu(Menu::make('Filters', ...$items), "bar-{$this->tab->id}.filter.names", 0.0, 28.0, function (ContextMenuClosed $closed) use ($choices): void {
        if (! is_null($closed->id)) {
            $this->acceptFilter($choices[(int) substr($closed->id, strlen('name-filter.'))]);
        }
    });
}

// The paths

public function fieldName(Side $side): string
{
    return $side === Side::LEFT ? 'left-path' : 'right-path';
}

public function typedPath(Side $side): string
{
    return $this->typing[$side->value] ?? $this->path($side);
}

public function typePath(Side $side, string $path): void
{
    $this->typing[$side->value] = $path;
}

/** Return in a field: the folder is read, and the keyboard goes to the rows. */
public function acceptPath(Side $side, string $path): void
{
    unset($this->typing[$side->value]);
    $this->browser()->compare($side, $path);
    $this->keyboard()->take();
}

/** The field says which folder is compared, so a path that was not accepted leaves with the keyboard. */
public function restorePath(Side $side): void
{
    unset($this->typing[$side->value]);
}

/** Escape in a field. What was typed goes with the keyboard, which the rows have again. */
public function leaveField(): void
{
    $this->keyboard()->take();
}

/** @param list<string> $paths */
public function dropped(Side $side, array $paths): void
{
    $this->typing = [];
    $this->dropSide = null;
    $this->browser()->drop($side, $paths);
    $this->show();
}

public function hovered(?Side $side): void
{
    if ($this->dropSide !== $side) {
        $this->dropSide = $side;
        $this->sheet()->draw();
    }
}

private function path(Side $side): string
{
    return $side === Side::LEFT ? $this->comparison()->session->left : $this->comparison()->session->right;
}

// What is shown

/**
 * Something about the tab changed. It can come from a command, from the reader or from this view. The keyboard
 * goes to the rows when the tab becomes the active one, also because another was closed.
 */
private function heard(Change $change, WorkspaceTab $tab): void
{
    if ($tab === $this->tab && ($change === Change::CLOSED || ! $tab->content instanceof FolderComparison)) {
        $this->letGo();

        return;
    }

    [$wasActive, $this->isActive] = [$this->isActive, app(Workspace::class)->active === $this->tab];

    if ($this->isActive && ! $wasActive && $this->sheet()->surface->drawable()) {
        $this->keyboard()->take();
    }

    if ($tab === $this->tab && $tab->content instanceof FolderComparison && $this->sheet()->surface->drawable()) {
        $this->show();
        $this->countSoon();
        $this->renderSoon();
    }
}

/**
 * The tab was closed, or shows something else now. Nothing is listened to any more, nothing waits to be done,
 * and the painter gives back the memory of its picture. A canvas that is attached after this begins anew.
 */
private function letGo(): void
{
    $this->hearing?->stop();
    $this->hearing = null;

    $this->later?->cancelAll();
    $this->sheet?->close();
}

/** A run has gone on. The counts and the commands wait for its end. */
private function progressed(WorkspaceTab $tab): void
{
    if ($tab === $this->tab && $tab->content instanceof FolderComparison && $this->sheet()->surface->drawable()) {
        $this->show();
        $this->renderSoon();
    }
}

/** Lists what a run could not do, as much as fits in a message. */
public function tellProblems(ShownRun $run): void
{
    $problems = $run->problems(12);
    $more = $run->progress()->errors - count($problems);
    $lines = [...$problems, ...($more > 0 ? ["and {$more} more"] : [])];

    app(Questions::class)->ask(new Question("{$run->errors()} in {$run->name()}", implode("\n", $lines), ['OK']), fn () => null);
}

/** The rows are drawn as they are now, within the rows there are. */
private function show(): void
{
    $this->comparison()->viewport->hold($this->comparison()->tree?->visibleCount() ?? 0, $this->layout()->seen());
    $this->sheet()->draw();
}

/**
 * The selection was changed here. The rows show it at once, and the status bar and the commands follow
 * when it has rested for a tenth of a second, so that swiping over many rows stays smooth.
 */
private function selectionChanged(): void
{
    $this->sheet()->draw();
    $this->later()->anew('tell', 0.1, static fn (object $view) => app(Workspace::class)->touch($view->tab));
}

private function countSoon(): void
{
    $this->later()->once('count', 0.0, static fn (object $view) => $view->counted());
}

private function counted(): void
{
    $this->status = $this->count();
    $this->renderSoon();
}

/** @return list<string> the files that are selected on each side, or with no selection the visible ones */
private function count(): array
{
    $comparison = $this->tab->content;
    $tree = $comparison instanceof FolderComparison ? $comparison->tree : null;

    if (is_null($tree) || $tree->isReading()) {
        return [''];
    }

    $isSelection = ! $comparison->selection->isEmpty();

    return array_map(fn ($tally) => $this->format()->tally($tally, $isSelection), $comparison->tallies());
}

private function renderSoon(): void
{
    $this->later()->once('render', 0.0, static fn (object $view) => $view->rendered());
}

private function rendered(): void
{
    if ($this->sheet()->surface->drawable()) {
        $this->refresh();
    }
}

private function later(): Later
{
    return $this->later ??= new Later($this, app('event-loop'));
}

private function picture(float $width, float $height, bool $whole): ?Drawing
{
    if (! $this->tab->content instanceof FolderComparison) {
        return null;
    }

    [$this->width, $this->height] = [$width, $height];

    return $this->painter()->draw($this->scene(), $whole);
}

private function scene(): FolderScene
{
    $comparison = $this->comparison();
    $messages = array_map(fn (Side $side) => $this->messageOn($side), Side::cases());

    return is_null($comparison->tree)
        ? new FolderScene($this->layout(), $comparison->session->settings->sort, messages: $messages, dropSide: $this->dropSide)
        : FolderScene::of($this->layout(), $comparison->tree, $comparison->selection, $this->hasFocus, $this->format(), $messages, $this->dropSide, $comparison->isWorkingOn(...), $comparison->noteOn(...));
}

/**
 * What a pane says in place of rows: that it has no folder yet, why its folder could not be read, or that
 * it is being read when that takes long enough to wonder about.
 */
private function messageOn(Side $side): ?string
{
    if ($this->path($side) === '') {
        return 'Drop a folder here';
    }

    $waited = $this->comparison()->awaited();

    if (is_null($waited)) {
        return $this->comparison()->tree?->root->error($side)?->value;
    }

    // A folder that is read in a moment shows its rows, and no word comes and goes before them.
    if ($waited < 0.25) {
        $this->later()->once('reading', 0.25 - $waited, static fn (object $view) => $view->sheet()->draw());

        return null;
    }

    return 'Reading…';
}

private function browser(): FolderBrowser
{
    return $this->browser ??= new FolderBrowser(app(Workspace::class), $this->tab);
}

private function painter(): FolderPainter
{
    return $this->painter ??= new FolderPainter(Palette::configured(), Lettering::in('interface'));
}

private function format(): Format
{
    return $this->format ??= app(Format::class);
}
@endscript
