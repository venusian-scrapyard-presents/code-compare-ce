@template
{{-- A text comparison: the toolbar, the thumbnail, the two paths, the lines of both sides on one canvas that
     scrolls as one list, and the status bar. What it shows is the tab's; it keeps only what the pointer is doing. --}}
<Column :name="$this->viewName()" fill>
    <CommandBar key="bar" :tab="$tab" />
    <Row name="body" fill>
        <Row name="overview" fill="vertical" :visible="$this->text()->display->thumbnail">
            <Canvas name="thumbnail" :surface="$this->thumbnail()->surface" fill="vertical" minSize="31 60" maxSize="31 0"
                @attached="thumbnailAttached" @resized="thumbnailAttached"
                @press="thumbnailPressed" @move="thumbnailMoved" @scroll="thumbnailScrolled" />
            <ScrollBar name="overview-down" :visible="$this->text()->display->thumbnailScrolls" :maximum="$this->overview()->last()" :page="$this->overview()->seen" :value="$this->overview()->top" @change="scrollThumbnailTo" />
        </Row>
        <Column name="sides" fill>
            <Row :key="$this->isShared() ? 'paths-shared' : 'paths'" fill="horizontal" :homogeneous="! $this->isShared()" spacing="3" :padding="[4, config('toolkit.scroll-bar'), 4, 0]">
                @foreach ($this->sides() as $side)
                <Row :key="$side->name" fill="horizontal" spacing="4" padding="0 4" :minSize="$this->paneSize($side)" :maxSize="$this->paneSize($side)">
                    <TextInput name="path" fill="horizontal" :value="$this->typedPath($side)" placeholder="File"
                        @change="fn (string $path) => $this->typePath($side, $path)" @submit="fn (string $path) => $this->acceptPath($side, $path)"
                        @cancel="leaveField" @blur="fn () => $this->restorePath($side)"
                        @drop="fn (array $paths) => $this->dropped($side, $paths)" @dragEnter="fn () => $this->hovered($side)" @dragLeave="fn () => $this->hovered(null)" />
                    <Button name="save" tooltip="Save this side" :visible="$this->isUnsaved($side)" @click="fn () => $this->save($side)">Save</Button>
                    <Button name="open" tooltip="Open another file on this side" @click="fn () => $this->openOn($side)">Open…</Button>
                </Row>
                @endforeach
            </Row>
            <Row :key="$this->filesName()" :name="$this->filesName()" fill="horizontal" :homogeneous="! $this->isShared()" spacing="3" :padding="[0, config('toolkit.scroll-bar'), 4, 0]">
                @foreach ($this->sides() as $side)
                <Row :key="$side->name" :name="'file-'.$side->name" fill="horizontal" spacing="12" padding="0 6" :minSize="$this->paneSize($side)" :maxSize="$this->paneSize($side)">
                    <Label name="facts" font="11" truncate>{{ $this->fileFacts($side) }}</Label>
                    <Button name="encoding" style="borderless" font="11" :color="config('colors.link-mark')" tooltip="Read this file in another encoding" :visible="$this->encodingOf($side) !== ''" :enabled="$this->encodings()->isOffered($this->text(), $side)" @click="fn () => $this->openEncodings($side)">{{ $this->encodingOf($side) }}</Button>
                    <Label name="ending" fill="horizontal" font="11" truncate>{{ $this->endingOf($side) }}</Label>
                </Row>
                @endforeach
            </Row>
            <Row name="panes" fill>
                <Canvas name="lines" :surface="$this->sheet()->surface" fill minSize="300 120" focusable :takesTab="$this->text()->display->fullEdit" :focus="$this->keyboard()" :cursors="$this->cursors()"
                    @attached="attached" @resized="resized" @focus="focused" @blur="blurred"
                    @press="pressed" @move="moved" @release="released" @scroll="scrolled" @text="entered" @command="commanded" @keyPress="keyed"
                    @drop="fn (array $paths, float $x) => $this->dropped($this->layout()->at($x, 0.0)->side, $paths)"
                    @dragEnter="fn (float $x) => $this->hovered($this->layout()->at($x, 0.0)->side)"
                    @dragMove="fn (float $x) => $this->hovered($this->layout()->at($x, 0.0)->side)"
                    @dragLeave="fn () => $this->hovered(null)" />
                <ScrollBar name="down" :maximum="$this->text()->viewport->last()" :page="$this->text()->viewport->seen" :value="$this->text()->viewport->top" @change="scrollTo" />
            </Row>
            <Row :key="$this->isShared() ? 'bars-shared' : 'bars'" fill="horizontal" :homogeneous="! $this->isShared()" spacing="3" :padding="[0, config('toolkit.scroll-bar'), 0, 0]">
                @foreach ($this->sides() as $side)
                <Row :key="$side->name" fill="horizontal" padding="0 0 0 6" :minSize="$this->paneSize($side)" :maxSize="$this->paneSize($side)">
                    <Label :name="'place-'.$side->name" font="11" minSize="150 0" maxSize="150 0" truncate>{{ $this->status()->placeOn($side) }}</Label>
                    <ScrollBar :name="'across-'.$side->name"horizontal fill="horizontal" :maximum="$this->text()->across->last()" :page="$this->text()->across->seen" :value="$this->text()->across->top" @change="scrollAcrossTo" />
                </Row>
                @endforeach
            </Row>
        </Column>
    </Row>
    <Column name="line" fill="horizontal" :visible="$this->text()->display->details">
        <Canvas name="details" :surface="$this->details()->surface" fill="horizontal" :minSize="[300, $this->detailsHeight()]" :maxSize="[0, $this->detailsHeight()]"
            @attached="detailsAttached" @resized="detailsAttached" @scroll="detailsScrolled" />
        <ScrollBar name="details-across" horizontal fill="horizontal" :maximum="$this->text()->detailsAcross->last()" :page="$this->text()->detailsAcross->seen" :value="$this->text()->detailsAcross->top" @change="scrollDetailsTo" />
    </Column>
    <Row name="message" fill="horizontal" padding="14 10" :visible="! is_null($this->text()->notice)">
        <Label name="notice" fill="horizontal" font="13" truncate>{{ $this->text()->notice ?? '' }}</Label>
    </Row>
    <Row name="progress" fill="horizontal" padding="3 8" spacing="8" :visible="$this->showsProgress()">
        <ProgressBar minSize="160 0" maxSize="160 0" :fraction="null" />
        <Label name="doing" fill="horizontal" font="11" truncate>{{ $this->text()->doing?->value ?? '' }}</Label>
    </Row>
    <Row name="failure" fill="horizontal" padding="3 8" :visible="$this->failure() !== ''">
        <Label name="errors" fill="horizontal" font="11" :color="config('colors.result-failed')" truncate>{{ $this->failure() }}</Label>
    </Row>
    <Row name="status" fill="horizontal" padding="3 8" spacing="12">
        <Label name="result" font="11" minSize="225 0" truncate>{{ $this->status()->result }}</Label>
        <Label name="row" font="11" minSize="300 0" truncate>{{ $this->status()->row }}</Label>
        <Label name="mode" font="11" minSize="70 0" textAlign="center" truncate>{{ $this->status()->mode }}</Label>
        <Label name="time" font="11" fill="horizontal" truncate>{{ $this->status()->time }}</Label>
    </Row>
</Column>
@endtemplate

@script
use App\Commands\Registry;
use App\Commands\TextCommands;
use App\Drawing\DetailsPainter;
use App\Drawing\DetailsScene;
use App\Drawing\Drawing;
use App\Drawing\Format;
use App\Drawing\Lettering;
use App\Drawing\Palette;
use App\Drawing\Sheet;
use App\Drawing\TextLayout;
use App\Drawing\TextPainter;
use App\Drawing\TextPart;
use App\Drawing\TextPlace;
use App\Drawing\TextScene;
use App\Drawing\ThumbnailLayout;
use App\Drawing\ThumbnailPainter;
use App\Drawing\ThumbnailScene;
use App\Window\CommandMenus;
use App\Text\Encoding;
use App\Text\Side;
use App\Text\Viewing\Differences;
use App\Views\KeyEffect;
use App\Views\Later;
use App\Views\TextKeys;
use App\Workspace\Change;
use App\Workspace\Clipboard;
use App\Workspace\EncodingChoice;
use App\Workspace\Hearing;
use App\Workspace\Questions;
use App\Workspace\Tab as WorkspaceTab;
use App\Workspace\TextBrowser;
use App\Workspace\TextComparison;
use App\Workspace\TextEditor;
use App\Workspace\TextFileInfo;
use App\Workspace\TextReader;
use App\Workspace\TextSaver;
use App\Workspace\TextStatus;
use App\Workspace\TextWork;
use App\Workspace\UnsavedText;
use App\Workspace\Viewport;
use App\Workspace\Workspace;
use Surface\Contracts\Input\Key;
use Surface\Contracts\Input\Modifiers;
use Surface\Contracts\Input\PointerButton;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Mail\Menus\ContextMenuClosed;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;
use Surface\Contracts\Toolkits\UI\CanvasCursor;
use Surface\Contracts\Toolkits\UI\Cursor;
use Surface\Contracts\Toolkits\UI\TextCommand;
use Surface\Contracts\Toolkits\UI\TextMotion;
use Surface\Toolkits\Menus\Menu;
use Surface\Toolkits\Menus\Separator as MenuSeparator;
use Surface\Toolkits\Menus\Toggle as MenuToggle;
use Surface\Toolkits\UI\KeyboardFocus;

/** The tab it shows, which holds a text comparison. */
public ?WorkspaceTab $tab = null;

private ?Sheet $sheet = null;

private ?Sheet $thumbnail = null;

/** The strip below both sides, with the two lines of the caret's row. */
private ?Sheet $details = null;

private ?KeyboardFocus $keyboard = null;

private ?TextBrowser $browser = null;

private ?TextEditor $editor = null;

private ?TextPainter $painter = null;

private ?ThumbnailPainter $thumbnailPainter = null;

private ?DetailsPainter $detailsPainter = null;

private ?Format $format = null;

/** Whether the tab had unsaved text when the workspace was last told of it. */
private bool $wasChanged = false;

/** When the rows of a paste began to be aligned, in nanoseconds of the machine's clock. */
private ?int $aligningSince = null;

/** The canvas's width and height in points, and the thumbnail's height. */
private float $width = 0.0;

private float $height = 0.0;

private float $thumbnailHeight = 0.0;

private bool $hasFocus = false;

/** Whether its tab was the active one when the workspace last changed. */
private bool $isActive = true;

/** Whether the caret shows at this moment: it blinks. */
private bool $caretShows = true;

/** Where the button went down, while it is held, and where the pointer is since. */
private ?TextPlace $grip = null;

private float $pointerX = 0.0;

private float $pointerY = 0.0;

/** The pane a dragged file is over. */
private ?Side $dropSide = null;

/** @var array<string, string> What is in a path's field and has not been accepted, by side. */
private array $typing = [];

/** Which rows of the comparison show in a thumbnail that scrolls, and what was on screen when it last followed. */
private ?Viewport $overview = null;

private ?array $followed = null;

/** The marks of the thumbnail, with the differences and the layout they were made for. */
private ?array $marks = null;

private ?Differences $markedDifferences = null;

private ?ThumbnailLayout $markedLayout = null;

/** The edited lines in the thumbnail, and how often the sides had been saved when they were found. */
private array $edits = [];

private ?int $editsSaved = null;

/** What it listens to while its tab shows the comparison. */
private ?Hearing $hearing = null;

private ?TextKeys $keys = null;

/** What it has put off: the next render, the word that the selection has changed, the next blink, and the next step of a drag past an edge. */
private ?Later $later = null;

/** The comparison, which measures its lines as this view draws them. */
public function text(): TextComparison
{
    $text = $this->tab->content;

    if ($text->ruler !== $this->painter()->ruler) {
        $text->measure($this->painter()->ruler, $this->painter()->rowHeight);
    }

    return $text;
}

public function sheet(): Sheet
{
    return $this->sheet ??= new Sheet($this->viewName(), $this->picture(...));
}

public function thumbnail(): Sheet
{
    return $this->thumbnail ??= new Sheet("{$this->viewName()}-thumbnail", $this->thumbnailPicture(...));
}

public function details(): Sheet
{
    return $this->details ??= new Sheet("{$this->viewName()}-details", $this->detailsPicture(...));
}

/** A name of its own for each tab: several text comparisons can be open, each with its canvases and painters. */
public function viewName(): string
{
    return "text-view-{$this->tab->id}";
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

public function layout(): TextLayout
{
    $text = $this->text();
    $lines = $text->editing?->comparison;

    return new TextLayout(
        $this->width,
        $this->height,
        $text->share,
        $text->viewport->top,
        round($text->across->top),
        is_null($lines) ? [1, 1] : [strlen((string) count($lines->left)), strlen((string) count($lines->right))],
        $text->display->lineNumbers,
        $this->painter()->rowHeight,
        digitWidth: $this->painter()->digitWidth,
    );
}

/** Whether the splitter was moved, so that what is above and below the panes has to follow it. */
public function isShared(): bool
{
    return $this->text()->share !== 500 && $this->width > 0.0;
}

/** @return array{float, float}|null the width the left pane has; the right one has the rest */
public function paneSize(Side $side): ?array
{
    return $side === Side::LEFT && $this->isShared() ? [$this->layout()->leftWidth, 0.0] : null;
}

/** @return list<CanvasCursor> */
public function cursors(): array
{
    $layout = $this->layout();

    if ($this->height <= 0.0 || $this->width <= 0.0) {
        return [];
    }

    $cursors = [new CanvasCursor($layout->divider(), Cursor::RESIZE_HORIZONTAL)];

    foreach (Side::cases() as $side) {
        if ($layout->text($side)->width > 0.0 && $this->text()->display->fullEdit) {
            $cursors[] = new CanvasCursor($layout->text($side), Cursor::TEXT);
        }
    }

    return $cursors;
}

public function status(): TextStatus
{
    return TextStatus::of($this->text());
}

/** The first of what is told of a side's file above it: its time and size on disk, and its format. */
public function fileFacts(Side $side): string
{
    $file = TextFileInfo::of($this->text(), $side);
    $format = $this->format ??= app(Format::class);

    return implode('     ', array_filter([
        $file->isNew ? 'New file' : '',
        $format->time($file->modified),
        is_null($file->size) ? '' : "{$format->size($file->size)} bytes",
        $file->format,
    ], fn (string $part) => $part !== ''));
}

public function encodingOf(Side $side): string
{
    return TextFileInfo::of($this->text(), $side)->encoding;
}

public function endingOf(Side $side): string
{
    return TextFileInfo::of($this->text(), $side)->ending;
}

/** The row of what is told of both files. It is made anew when the sides take another share of the width. */
public function filesName(): string
{
    return $this->isShared() ? 'files-shared' : 'files';
}

public function encodings(): EncodingChoice
{
    return app(EncodingChoice::class);
}

/** Opens the menu of the encodings a side's file can be read in, under the name of the one it has. */
public function openEncodings(Side $side): void
{
    $chosen = $this->encodings()->chosen($this->text(), $side);
    $items = array_map(fn (Encoding $encoding) => MenuToggle::make($encoding->title(), "encoding.{$encoding->name}", $encoding === $chosen), Encoding::cases());
    $menu = Menu::make('Encoding', MenuToggle::make('As Found in the File', 'encoding.', is_null($chosen)), MenuSeparator::make(), ...$items);

    $this->contextMenu($menu, "{$this->viewName()}.body.sides.{$this->filesName()}.file-{$side->name}.encoding", 0.0, 20.0, function (ContextMenuClosed $closed) use ($side): void {
        if (! is_null($closed->id)) {
            $name = substr($closed->id, strlen('encoding.'));
            $this->encodings()->choose($this->tab, $side, array_find(Encoding::cases(), fn (Encoding $encoding) => $encoding->name === $name));
        }
    });
}

public function isUnsaved(Side $side): bool
{
    return $this->text()->editing?->isModified($side) ?? false;
}

public function save(Side $side): void
{
    app(TextSaver::class)->save($this->tab, $side);
}

/** Aligning what was pasted is told of only when it takes long, or the panes would jump at each paste. */
public function showsProgress(): bool
{
    return match ($this->text()->doing) {
        null => false,
        TextWork::ALIGN_PASTE => ! is_null($this->aligningSince) && hrtime(true) - $this->aligningSince >= 300_000_000,
        default => true,
    };
}

/** Why the files could not be read, in full. In a narrow pane its message is cut. */
public function failure(): string
{
    return implode(' ', array_filter(array_map($this->text()->error(...), Side::cases())));
}

// The canvas

public function attached(int $width, int $height, float $scale): void
{
    if (is_null($this->hearing)) {
        $this->hearing = new Hearing($this);
        $this->hearing->to(app(Workspace::class)->onChange(...), static fn (object $view, Change $change, WorkspaceTab $tab) => $view->heard($change, $tab));
    }

    app(TextReader::class)->follow($this->tab);
    $this->keyboard()->take();
    $this->resized($width, $height, $scale);
}

public function resized(int $width, int $height, float $scale): void
{
    [$this->width, $this->height] = [$width / $scale, $height / $scale];
    $this->show();
}

public function focused(): void
{
    $this->hasFocus = $this->text()->hasKeyboard = true;
    $this->show();
    $this->selectionChanged();
}

/** What has the keyboard now may be a path, whose keys must not reach the text through the menus. */
public function blurred(): void
{
    $this->hasFocus = $this->text()->hasKeyboard = false;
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

    [$this->grip, $this->pointerX, $this->pointerY] = [$place, $x, $y];

    if ($place->part === TextPart::SPLITTER || is_null($this->text()->rows)) {
        return;
    }

    if (! is_null($bar = $this->text()->rows->at($place->height)?->bar)) {
        $this->grip = null;
        $this->text()->toggleBar($bar->from);
        app(Workspace::class)->touch($this->tab);

        return;
    }

    $row = $this->text()->rows->at($place->height)?->row;

    if ($place->isOnButtons && ! is_null($row) && $this->editor()->pressButton($place->side, $row)) {
        $this->grip = null;
        $this->textChanged();

        return;
    }

    // Command or Control adds a row to those selected, or takes it out.
    $adds = $modifiers->meta || $modifiers->control;

    $place->part === TextPart::GUTTER
        ? $this->browser()->pressRow($place->side, $place->height, $clicks, $modifiers->shift, $adds)
        : $this->browser()->press($place->side, $place->height, $place->x, $clicks, $modifiers->shift, $adds);

    // Adding or taking out one row does not go on to those the pointer passes over.
    $this->grip = $adds && $this->text()->selection->isOfRows() ? null : $place;
    $this->selectionChanged();
}

/** @param list<PointerButton> $buttons */
public function moved(float $x, float $y, array $buttons, Modifiers $modifiers): void
{
    if (is_null($this->grip) || ! in_array(PointerButton::LEFT, $buttons, true)) {
        return;
    }

    [$this->pointerX, $this->pointerY] = [$x, $y];

    if ($this->grip->part === TextPart::SPLITTER) {
        $this->text()->share = $this->layout()->shareAt($x);
        $this->show();
    } elseif (! is_null($this->text()->selection)) {
        $this->drag();
        $this->pullSoon();
    }
}

public function released(float $x, float $y, PointerButton $button, int $clicks, Modifiers $modifiers): void
{
    if ($button === PointerButton::LEFT) {
        $this->grip = null;
        $this->later()->cancel('pull');
    }
}

/** A wheel counts in lines and a touchpad in points. Up is a distance down the list, and right one to the right. */
public function scrolled(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): void
{
    $rowHeight = $this->painter()->rowHeight;
    $this->text()->viewport->scrollBy(-($precise ? $dy / $rowHeight : $dy));
    $this->text()->across->scrollBy($precise ? $dx : $dx * $rowHeight);
    $this->draw();
}

public function scrollTo(float $top): void
{
    $this->text()->viewport->scrollTo($top);
    $this->draw();
}

public function scrollAcrossTo(float $left): void
{
    $this->text()->across->scrollTo($left);
    $this->draw();
}

/** Go on selecting to where the pointer is, on the side the drag began on. */
private function drag(): void
{
    $layout = $this->layout();
    $this->browser()->drag($layout->at(0.0, $this->pointerY)->height, $layout->across($this->grip->side, $this->pointerX));
    $this->selectionChanged();
}

/** While a drag is held past an edge the text goes on moving, faster the further out the pointer is. */
private function pullSoon(): void
{
    [$down, $across] = $this->pull();

    if (is_null($this->grip) || ($down === 0.0 && $across === 0.0)) {
        return;
    }

    $this->later()->once('pull', 0.04, static fn (object $view) => $view->pulled());
}

private function pulled(): void
{
    if (is_null($this->grip) || is_null($this->text()->selection)) {
        return;
    }

    [$down, $across] = $this->pull();
    $this->text()->viewport->scrollBy($down);
    $this->text()->across->scrollBy($across);
    $this->drag();
    $this->pullSoon();
    $this->renderSoon();
}

/** @return array{float, float} how many rows and points to scroll by at a time, with the pointer where it is */
private function pull(): array
{
    if (is_null($this->grip)) {
        return [0.0, 0.0];
    }

    [$down, $columns] = $this->layout()->pull($this->grip, $this->pointerX, $this->pointerY);

    return [$down, $columns * $this->painter()->ruler->cell];
}

/** Opens the menu of what was clicked, made of the commands. */
private function openMenu(TextPlace $place, float $x, float $y): void
{
    $text = $this->text();

    if (is_null($text->rows) || $place->part === TextPart::SPLITTER) {
        return;
    }

    if (! is_null($bar = $text->rows->at($place->height)?->bar)) {
        $text->bar = $bar->from;
        $this->openMenuOf('Gap', TextCommands::barMenu($bar->isOpen), 'body.sides.panes.lines', $x, $y);

        return;
    }

    $this->browser()->pressForMenu($place->side, $place->height, $place->x, $place->part === TextPart::GUTTER);
    $this->selectionChanged();
    $this->openMenuOf('Text', TextCommands::contextMenu(), 'body.sides.panes.lines', $x, $y);
}

/** @param list<list<string>> $sections */
private function openMenuOf(string $title, array $sections, string $on, float $x, float $y): void
{
    $this->contextMenu(app(CommandMenus::class)->contextMenu($title, $sections), "{$this->viewName()}.{$on}", $x, $y);
}

// The keyboard

public function entered(string $typed): void
{
    if (! is_null($this->text()->selection)) {
        $this->editor()->type($typed);
        $this->textChanged();
    }
}

public function keyed(Key $key, Modifiers $modifiers, bool $repeat): void
{
    $this->keys()->press($key, $modifiers, $repeat);
}

public function commanded(TextCommand $command, ?TextMotion $motion): void
{
    if (is_null($this->text()->selection)) {
        return;
    }

    // What was typed while the texts were being aligned is still to come, and this comes after it.
    if ($this->text()->isHolding()) {
        $this->text()->whenFree(fn () => $this->carryOut($command, $motion));
    } else {
        $this->carryOut($command, $motion);
    }
}

private function carryOut(TextCommand $command, ?TextMotion $motion): void
{
    match ($this->keys()->carryOut($command, $motion)) {
        KeyEffect::EDITED => $this->textChanged(),
        KeyEffect::MOVED => $this->selectionChanged(),
        KeyEffect::NOTHING => null,
    };
}

private function keys(): TextKeys
{
    return $this->keys ??= new TextKeys($this->browser(), $this->editor(), app(Registry::class));
}

// The thumbnail

public function thumbnailAttached(int $width, int $height, float $scale): void
{
    $this->thumbnailHeight = $height / $scale;
    $this->thumbnail()->draw();
}

/**
 * Which rows show in it. Without scrolling it has them all. One that scrolls follows the text, and stays where it
 * was scrolled to while the text rests.
 */
public function overview(): Viewport
{
    $overview = $this->overview ??= new Viewport;
    $rows = $this->text()->display->thumbnailScrolls ? count($this->text()->editing?->comparison ?? []) : 0;
    $overview->hold($rows, (float) new ThumbnailLayout($this->thumbnailHeight, $rows)->room());
    $seen = $rows > 0 ? $this->seenRows() : null;

    if ($seen !== $this->followed) {
        $this->followed = $seen;

        if (! is_null($seen)) {
            $overview->revealSpan($seen[0], $seen[1] + 1);
        }
    }

    return $overview;
}

public function thumbnailPressed(float $x, float $y, PointerButton $button, int $clicks, Modifiers $modifiers): void
{
    if ($button === PointerButton::RIGHT) {
        $this->openMenuOf('Thumbnail', TextCommands::thumbnailMenu(), 'body.overview.thumbnail', $x, $y);
    } elseif ($button === PointerButton::LEFT) {
        $this->jump($y);
    }
}

/** @param list<PointerButton> $buttons */
public function thumbnailMoved(float $x, float $y, array $buttons, Modifiers $modifiers): void
{
    if (in_array(PointerButton::LEFT, $buttons, true)) {
        $this->jump($y);
    }
}

public function thumbnailScrolled(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): void
{
    if ($this->text()->display->thumbnailScrolls) {
        $this->scrollThumbnailTo($this->overview()->top - ($precise ? $dy : $dy * 3));
    } else {
        $this->scrolled(0.0, $dy, $precise, $x, $y, $modifiers);
    }
}

public function scrollThumbnailTo(float $top): void
{
    $this->overview()->scrollTo($top);
    $this->thumbnail()->draw();
}

private function jump(float $y): void
{
    if (! is_null($this->text()->rows)) {
        $this->browser()->jump($this->thumbnailLayout()->rowAt($y));
        $this->keyboard()->take();
        $this->selectionChanged();
    }
}

private function thumbnailLayout(): ThumbnailLayout
{
    $overview = $this->overview();

    return new ThumbnailLayout(
        $this->thumbnailHeight,
        count($this->text()->editing?->comparison ?? []),
        $this->text()->display->thumbnailScrolls,
        (int) round($overview->top),
    );
}

// The details of the caret's row

public function detailsHeight(): float
{
    return $this->detailsPainter()->height;
}

public function detailsAttached(int $width, int $height, float $scale): void
{
    $this->text()->seeDetails($width / $scale - $this->detailsPainter()->start);
    $this->details()->draw();
    $this->renderSoon();
}

/** Sideways it moves the two lines, and up or down the text above it. */
public function detailsScrolled(float $dx, float $dy, bool $precise, float $x, float $y, Modifiers $modifiers): void
{
    if ($dx !== 0.0) {
        $this->scrollDetailsTo($this->text()->detailsAcross->top + ($precise ? $dx : $dx * $this->painter()->rowHeight));
    }

    if ($dy !== 0.0) {
        $this->scrolled(0.0, $dy, $precise, $x, $y, $modifiers);
    }
}

public function scrollDetailsTo(float $left): void
{
    $this->text()->detailsAcross->scrollTo($left);
    $this->details()->draw();
}

private function detailsPicture(float $width, float $height, bool $whole): ?Drawing
{
    if (! $this->tab->content instanceof TextComparison) {
        return null;
    }

    $text = $this->text();
    $text->seeDetails($width - $this->detailsPainter()->start);

    return $this->detailsPainter()->draw(is_null($text->editing)
        ? new DetailsScene($width, $height)
        : DetailsScene::of($width, $height, round($text->detailsAcross->top), $text->editing->comparison, $text->differences, $text->selection->row), $whole);
}

private function detailsPainter(): DetailsPainter
{
    return $this->detailsPainter ??= new DetailsPainter(Palette::configured(), Lettering::in('code'), Lettering::in('numbers'));
}

// The paths

public function typedPath(Side $side): string
{
    return $this->typing[$side->name] ?? $this->text()->path($side);
}

public function typePath(Side $side, string $path): void
{
    $this->typing[$side->name] = $path;
}

/**
 * Return in a field: the file is read, and the keyboard goes to the text. Both files are read then, so the
 * unsaved text of either side is asked about first.
 */
public function acceptPath(Side $side, string $path): void
{
    unset($this->typing[$side->name]);
    app(UnsavedText::class)->settle([$this->tab], fn () => $this->browser()->compare($side, $path));
    $this->keyboard()->take();
}

/** The field says which file is compared, so a path that was not accepted leaves with the keyboard. */
public function restorePath(Side $side): void
{
    unset($this->typing[$side->name]);
}

/** Escape in a path. What was typed goes with the keyboard, which the text has again. */
public function leaveField(): void
{
    $this->keyboard()->take();
}

public function openOn(Side $side): void
{
    $path = $this->text()->path($side) ?: $this->text()->path($side->other());

    $this->openFile(new OpenRequest('Choose a file to compare', $path === '' ? null : dirname($path)), function (OpenAnswered $answer) use ($side): void {
        if (! is_null($answer->path)) {
            $this->acceptPath($side, $answer->path);
        }
    });
}

/** @param list<string> $paths */
public function dropped(Side $side, array $paths): void
{
    $this->typing = [];
    $this->dropSide = null;
    app(UnsavedText::class)->settle([$this->tab], fn () => $this->browser()->drop($side, $paths));
    $this->show();
}

public function hovered(?Side $side): void
{
    if ($this->dropSide !== $side) {
        $this->dropSide = $side;
        $this->sheet()->draw();
    }
}

// What is shown

/**
 * Something about the tab changed. It can come from a command, from the reader or from this view. The keyboard
 * goes to the text when the tab becomes the active one, also because another was closed.
 */
private function heard(Change $change, WorkspaceTab $tab): void
{
    if ($tab === $this->tab && ($change === Change::CLOSED || ! $tab->content instanceof TextComparison)) {
        $this->letGo();

        return;
    }

    [$wasActive, $this->isActive] = [$this->isActive, app(Workspace::class)->active === $this->tab];

    if (! $this->tab->content instanceof TextComparison || ! $this->sheet()->surface->drawable()) {
        return;
    }

    if ($this->isActive && ! $wasActive) {
        $this->keyboard()->take();
    }

    if ($tab === $this->tab) {
        $this->wasChanged = $tab->isChanged();
        $this->watchAligning();
        $this->show();
        $this->renderSoon();
    }
}

/**
 * The tab was closed, or shows something else now. Nothing is listened to any more, nothing waits to be done,
 * and the painters give back the memory of their pictures. A canvas that is attached after this begins anew.
 */
private function letGo(): void
{
    $this->hearing?->stop();
    $this->hearing = null;

    $this->later?->cancelAll();
    $this->sheet?->close();
    $this->thumbnail?->close();
    $this->details?->close();
}

/** Look again whether what was pasted is still being aligned, once that would have taken long. */
private function watchAligning(): void
{
    if ($this->text()->doing !== TextWork::ALIGN_PASTE) {
        $this->aligningSince = null;
    } elseif (is_null($this->aligningSince)) {
        $this->aligningSince = hrtime(true);
        $this->later()->anew('aligning', 0.31, static fn (object $view) => $view->renderSoon());
    }
}

/** The text is drawn as it is now, within the rows and columns there are. */
private function show(): void
{
    $layout = $this->layout();
    $this->text()->see($layout->seen(), $layout->seenAcross());
    $this->draw();
}

private function draw(): void
{
    $this->sheet()->draw();
    $this->thumbnail()->draw();
    $this->details()->draw();
}

/**
 * Something was done to the texts here. They show it at once. Everything else follows as for a selection,
 * except that work to be done away from the window is begun now, and that the tab's mark for unsaved text
 * and the window, which must not close then, never wait.
 */
private function textChanged(): void
{
    if ($this->text()->isBusy() || $this->tab->isChanged() !== $this->wasChanged) {
        $this->blinkAnew();
        app(Workspace::class)->touch($this->tab);
    } else {
        $this->selectionChanged();
    }
}

/**
 * The caret or the selection was changed here. The text shows it at once, and the commands follow when it has
 * rested for a tenth of a second, so that selecting with the pointer stays smooth.
 */
private function selectionChanged(): void
{
    $this->blinkAnew();
    $this->draw();
    $this->later()->anew('tell', 0.1, static fn (object $view) => app(Workspace::class)->touch($view->tab));
}

/** The caret shows, and goes on blinking from now while the text has the keyboard. */
private function blinkAnew(): void
{
    $this->caretShows = true;
    $this->later()->cancel('blink');

    if ($this->hasFocus) {
        $this->blinkSoon();
    }
}

private function blinkSoon(): void
{
    $this->later()->anew('blink', 0.6, static fn (object $view) => $view->blink());
}

private function blink(): void
{
    // A canvas that was taken away says nothing of the keyboard any more.
    if (! $this->sheet()->surface->drawable()) {
        return;
    }

    $this->caretShows = ! $this->caretShows;
    $this->sheet()->draw();
    $this->blinkSoon();
}

private function renderSoon(): void
{
    $this->later()->once('render', 0.0, static fn (object $view) => $view->rendered());
}

private function later(): Later
{
    return $this->later ??= new Later($this, app('event-loop'));
}

private function rendered(): void
{
    if ($this->tab->content instanceof TextComparison && $this->sheet()->surface->drawable()) {
        $this->refresh();
    }
}

private function picture(float $width, float $height, bool $whole): ?Drawing
{
    if (! $this->tab->content instanceof TextComparison) {
        return null;
    }

    [$this->width, $this->height] = [$width, $height];
    $scene = $this->scene();

    // Marks that take long to work out come a few at a time, and the window goes on meanwhile.
    if ($scene->isBehind) {
        $this->sheet()->draw();
    }

    return $this->painter()->draw($scene, $whole);
}

private function scene(): TextScene
{
    $text = $this->text();

    if (is_null($text->editing)) {
        return new TextScene($this->layout(), messages: array_map($this->messageOn(...), Side::cases()), dropSide: $this->dropSide);
    }

    $until = hrtime(true) + 30_000_000;

    return TextScene::of(
        $this->layout(),
        $text->editing->comparison,
        $text->rows,
        $text->differences,
        $text->selection,
        $text->ruler,
        hasFocus: $this->hasFocus,
        hasCaret: $this->caretShows && $text->display->fullEdit,
        hasCounts: $text->display->hiddenCounts,
        hasWhitespace: $text->display->whitespace,
        dropSide: $this->dropSide,
        goesOn: static fn () => hrtime(true) < $until,
        editing: $text->editing,
        buttons: $text->buttons(),
    );
}

/** What a pane says in place of its lines: that it has no file yet, or why its file could not be read. */
private function messageOn(Side $side): ?string
{
    return $this->text()->path($side) === '' ? 'Drop a file here' : $this->text()->error($side);
}

private function thumbnailPicture(float $width, float $height, bool $whole): ?Drawing
{
    if (! $this->tab->content instanceof TextComparison) {
        return null;
    }

    $this->thumbnailHeight = $height;
    $painter = $this->thumbnailPainter ??= new ThumbnailPainter(Palette::configured());
    $text = $this->text();

    if (is_null($text->editing)) {
        return $painter->draw(new ThumbnailScene($this->thumbnailLayout()), $whole);
    }

    $layout = $this->thumbnailLayout();
    $saves = $text->editing->source()->saves;
    $isOther = $text->differences !== $this->markedDifferences || $layout != $this->markedLayout;

    if ($isOther) {
        $this->marks = ThumbnailScene::marksOf($layout, $text->editing->comparison, $text->differences->ignoringUnimportant);
        [$this->markedDifferences, $this->markedLayout] = [$text->differences, $layout];
    }

    if ($isOther || $saves !== $this->editsSaved) {
        [$this->edits, $this->editsSaved] = [ThumbnailScene::editsOf($layout, $text->editing), $saves];
    }

    return $painter->draw(new ThumbnailScene($layout, $this->marks, $this->seenRows(), $text->selection->row, $this->edits), $whole);
}

/** @return array{int, int}|null the first and the last row on screen */
private function seenRows(): ?array
{
    $text = $this->text();
    $places = $text->rows->between($text->viewport->top, $text->viewport->top + $text->viewport->seen);

    return $places ? [$places[0]->row, array_last($places)->row] : null;
}

private function browser(): TextBrowser
{
    return $this->browser ??= new TextBrowser(app(Workspace::class), $this->tab);
}

private function editor(): TextEditor
{
    return $this->editor ??= new TextEditor(app(Workspace::class), $this->tab, app(Clipboard::class), app(Questions::class));
}

private function painter(): TextPainter
{
    return $this->painter ??= new TextPainter(Palette::configured(), Lettering::in('code'), Lettering::in('numbers'));
}
@endscript
