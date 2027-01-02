<?php

namespace App\Workspace;

use App\Sessions\Session;
use App\Sessions\TextFilter;
use App\Text\Editing\EditableComparison;
use App\Text\Encoding;
use App\Text\Recovery\LostComparison;
use App\Text\RowRuns;
use App\Text\Saving\TextFile;
use App\Text\Side;
use App\Text\Viewing\CopyButtons;
use App\Text\Viewing\Differences;
use App\Text\Viewing\Ruler;
use App\Text\Viewing\Selection;
use App\Text\Viewing\Viewpoint;
use App\Text\Viewing\VisibleRows;
use Closure;

/**
 * An open text comparison: the two texts once they have been read, which of their rows are shown, the
 * caret and the selection, and where it is scrolled to.
 */
class TextComparison extends Comparison
{
    /** Null until the two files have been read. */
    public private(set) ?EditableComparison $editing = null;

    /** The rows that are shown. There are these three whenever there are texts. */
    public private(set) ?VisibleRows $rows = null;

    public private(set) ?Differences $differences = null;

    public private(set) ?Selection $selection = null;

    /** Where the rows are scrolled to, counted in rows. */
    public readonly Viewport $viewport;

    /** How far the lines of both sides are scrolled sideways, in points. */
    public readonly Viewport $across;

    /** The same for the two lines of the caret's row that are shown below both sides. */
    public readonly Viewport $detailsAcross;

    /** @var array<string, true> The sides the user wants to edit although the file looks binary, by name. */
    public array $binariesAllowed = [];

    /** @var array<string, TextFile> The files to be read again in an encoding that was just chosen, by the side's name. */
    private array $toRead = [];

    public private(set) TextDisplay $display;

    /** Where the characters of a line stand. The view that draws them gives its own. */
    public private(set) Ruler $ruler;

    /** The left side's share of the width, in thousandths. */
    public int $share = 500;

    /** Something to tell the user that needs no answer, until the next thing they do. */
    public private(set) ?string $notice = null;

    /** What it waits to have done, and what is being done. */
    public private(set) ?TextWork $wanted = null;

    public private(set) ?TextWork $doing = null;

    /** How long reading and comparing took, in seconds. */
    public private(set) ?float $seconds = null;

    /** How many difference sections matter, and how many do not. */
    public private(set) array $sections = [0, 0];

    /** The bar whose menu was opened last, by the first row it hides. */
    public ?int $bar = null;

    /** @var array<string, Encoding> The encodings the files are read in to begin with, where the user chose one, by the side's name. */
    private array $encodings = [];

    /** @var array<string, string> Why a side could not be read, by the side's name. */
    private array $errors = [];

    /** @var list<int> The bars that were opened, by the first row they hide. */
    private array $openedBars = [];

    /** How high a row is, in points. */
    private float $rowHeight = 15.0;

    /** How many columns the longest line has. */
    private float $columns = 0.0;

    /** @var list<Closure(): void> What was done to it while something else was being done, in order. */
    private array $held = [];

    /**
     * @param  Origin|null  $origin  Null when it was not opened from a folder comparison.
     * @param  list<Side>  $new  The sides whose path is where a file is to be, and not one that has to be there.
     * @param  LostComparison|null  $lost  The recovered text it is to open with. Null once that is there.
     */
    public function __construct(
        Session $session,
        public private(set) ?Origin $origin = null,
        private array $new = [],
        public private(set) ?LostComparison $lost = null,
    ) {
        parent::__construct($session);
        $this->viewport = new Viewport;
        $this->across = new Viewport;
        $this->detailsAcross = new Viewport;
        $this->display = new TextDisplay;
        $this->ruler = new Ruler;

        // With one path missing the file on the other side is shown alone.
        $this->wanted = $session->left === '' && $session->right === '' ? null : TextWork::READ;
    }

    public function kind(): TabKind
    {
        return TabKind::TEXT;
    }

    /**
     * A file opened from a folder comparison is found again through that, not through the list.
     */
    public function isRemembered(): bool
    {
        return is_null($this->origin);
    }

    public function path(Side $side): string
    {
        return $side === Side::LEFT ? $this->session->left : $this->session->right;
    }

    /**
     * Whether a side may have no file yet, since saving is what makes it.
     */
    public function isNew(Side $side): bool
    {
        return in_array($side, $this->new, true);
    }

    /**
     * Take the row of a folder comparison that has the same files.
     */
    public function belongTo(Origin $origin): void
    {
        $this->origin = $origin;
    }

    /**
     * The recovered text is in it now.
     */
    public function recovered(): void
    {
        $this->lost = null;
    }

    /**
     * Take over the new files of the comparison it takes the place of, on each side whose path is the same.
     */
    public function keepNew(self $before): void
    {
        $this->new = array_values(array_filter(Side::cases(), fn (Side $side) => $before->path($side) === $this->path($side)
            && ($before->isNew($side) || $before->editing?->file($side)->isNew())));
    }

    /**
     * Take over what was known of the same two files in a comparison that had them on the other sides, and
     * how they were shown.
     */
    public function turnFrom(self $before): void
    {
        $this->new = [];

        foreach (Side::cases() as $side) {
            $was = $side->other();
            $file = $before->editing?->file($was);

            if ($before->isNew($was) || $file?->isNew()) {
                $this->new[] = $side;
            }

            if (! is_null($chosen = is_null($file) ? $before->encoding($was) : $file->chosen)) {
                $this->encodings[$side->name] = $chosen;
            }

            if (isset($before->binariesAllowed[$was->name])) {
                $this->binariesAllowed[$side->name] = true;
            }
        }

        $this->origin = $before->origin;
        $this->share = $before->share;
        $this->show($before->display);
    }

    /**
     * The encoding a side is first read in, or null for the one its bytes show.
     */
    public function encoding(Side $side): ?Encoding
    {
        return $this->encodings[$side->name] ?? null;
    }

    /**
     * Take the texts, with the caret at the start.
     */
    public function load(EditableComparison $editing): void
    {
        $this->editing = $editing;
        $this->selection = new Selection;
        $this->errors = [];
        $this->replaced();
    }

    /**
     * Take the texts while their rows are still being found. They can be looked at, and what is done to them waits.
     */
    public function preview(EditableComparison $growing): void
    {
        $this->load($growing);
    }

    /**
     * More rows were found below those that are shown.
     */
    public function grow(RowRuns $rows): void
    {
        $this->editing->comparison->grow($rows);
        $this->arrange();
    }

    /**
     * Every row was found. Nothing that was shown changes, and the caret and the scroll position stay.
     */
    public function complete(EditableComparison $editing): void
    {
        $this->editing = $editing;
        $this->arrange();
    }

    /**
     * Let go of texts whose rows were not all found.
     */
    public function abandon(): void
    {
        [$this->editing, $this->rows, $this->differences, $this->selection, $this->sections] = [null, null, null, null, [0, 0]];
    }

    /**
     * Say that the texts or their rows are others than before. The caret stays on its line when that
     * is still there.
     *
     * @param  int|null  $line  The number of the caret's line before, when only the rows are others.
     */
    public function replaced(?int $line = null): void
    {
        $comparison = $this->editing->comparison;
        $side = $this->selection->side;
        $row = is_null($line) ? $this->selection->row : $comparison->rowOf($side, $line);
        $offset = $this->selection->offset;

        $this->measureLines();
        $this->openedBars = [];
        $this->bar = null;
        $row = max(0, min($row, count($comparison) - 1));
        $this->selection->place($side, $row, min($offset, strlen($this->text($side, $row))));
        $this->arrange();
    }

    /**
     * Say that a command changed the texts or their rows, after the caret or the selection was put where
     * it goes. What was marked in rows that did not change is still known.
     *
     * @param  int  $rowsBefore  How many rows there were.
     * @param  bool  $isInLine  Whether only the text of the caret's line is another.
     */
    public function edited(int $rowsBefore, bool $isInLine = false): void
    {
        $added = count($this->editing->comparison) - $rowsBefore;

        if ($isInLine) {
            $caretLine = $this->text($this->selection->side, $this->selection->row);
            $this->columns = max($this->columns, new Ruler(tabStop: $this->ruler->tabStop)->widest([$caretLine]));
        } else {
            $this->measureLines();
        }

        if ($added !== 0) {
            // The rows of a bar further down have other numbers now.
            $from = $this->selection->row - max(0, $added);
            $this->openedBars = array_map(fn (int $row) => $row > $from ? $row + $added : $row, $this->openedBars);
        }

        $this->arrange(clone $this->differences);
    }

    /**
     * What an undo is to come back to.
     */
    public function viewpoint(): Viewpoint
    {
        return new Viewpoint($this->selection, $this->viewport->top, $this->across->top);
    }

    /**
     * Go back to where the caret, the selection and the text were. The rows are arranged by now.
     */
    public function returnTo(Viewpoint $viewpoint): void
    {
        $last = count($this->editing->comparison) - 1;
        $selection = clone $viewpoint->selection;

        // Settings of the view may have changed since, so a row there may not be shown any more.
        if (max($selection->row, $selection->ends()[1][0]) > $last || ! $this->rows->has($selection->row)) {
            $row = $this->rows->nearest(min($last, $selection->row)) ?? 0;
            $selection->place($selection->side, $row, $row === $selection->row ? $selection->offset : 0);
        }

        $this->selection = $selection;
        $this->viewport->scrollTo($viewpoint->top);
        $this->across->scrollTo($viewpoint->left);
    }

    /**
     * The copy buttons in the gutters, as the rows and the selection are now.
     */
    public function buttons(): CopyButtons
    {
        return new CopyButtons(
            $this->editing->comparison,
            $this->differences,
            $this->rows,
            $this->selection,
            ! $this->editing->isReadOnly(Side::LEFT),
            ! $this->editing->isReadOnly(Side::RIGHT),
        );
    }

    /**
     * Work out which rows are shown, from the session's filter and how the tab is shown. The caret's
     * row, or the one that takes its place, stays at its height on screen.
     *
     * @param  Differences|null  $differences  Those of the same comparison, to go on with what they know.
     */
    public function arrange(?Differences $differences = null): void
    {
        if (is_null($this->editing)) {
            return;
        }

        $comparison = $this->editing->comparison;
        $settings = $this->session->settings;
        $isIgnoring = $settings->comparison->ignoreUnimportant;
        $height = $this->rows?->topOf($this->selection->row);
        $height = is_null($height) ? null : $height - $this->viewport->top;

        $this->differences = $differences ?? new Differences($comparison, $isIgnoring);
        $this->sections = $this->differences->count();
        $this->rows = VisibleRows::of(
            $comparison,
            differences: in_array($settings->filter, [TextFilter::ALL, TextFilter::DIFFERENCES], true),
            same: in_array($settings->filter, [TextFilter::ALL, TextFilter::SAME], true),
            ignoringUnimportant: $isIgnoring,
            context: $this->display->context && $settings->filter === TextFilter::DIFFERENCES ? $this->display->contextRows : 0,
            barHeight: ($this->display->hiddenCounts ? 8.0 : 1.0) / $this->rowHeight,
            opened: $this->openedBars,
        );
        $this->viewport->hold($this->rows->height());
        $this->holdAcross();
        $row = $this->rows->nearest($this->selection->row);

        if (! is_null($row) && $row !== $this->selection->row) {
            $this->display->fullEdit
                ? $this->selection->place($this->selection->side, $row)
                : $this->selection->selectRows($this->selection->side, [$row]);
        }

        if (! is_null($row) && ! is_null($height) && $height >= 0.0 && $height < $this->viewport->seen) {
            $this->viewport->scrollTo($this->rows->topOf($row) - $height);
        }
    }

    /**
     * Take another session, and show the rows its settings ask for.
     */
    public function use(Session $session): void
    {
        parent::use($session);
        $this->openedBars = [];
        $this->arrange();
    }

    public function show(TextDisplay $display): void
    {
        $this->openedBars = $display->context === $this->display->context ? $this->openedBars : [];
        $this->display = $display;
        $this->arrange();
    }

    /**
     * Take how the view measures text, and how high its rows are in points.
     */
    public function measure(Ruler $ruler, float $rowHeight): void
    {
        [$this->ruler, $this->rowHeight] = [$ruler, $rowHeight];
        $this->arrange();
    }

    /**
     * Take how much of the rows and of the lines can be seen.
     *
     * @param  float  $rows  In rows.
     * @param  float  $across  In points, on the narrower side.
     */
    public function see(float $rows, float $across): void
    {
        $this->viewport->hold($this->rows?->height() ?? 0.0, $rows);
        $this->holdAcross($across);
    }

    /**
     * Show the rows a bar hides, under it, or hide them again.
     *
     * @param  int  $row  The first row it hides.
     */
    public function toggleBar(int $row): void
    {
        $this->openedBars = in_array($row, $this->openedBars, true)
            ? array_values(array_diff($this->openedBars, [$row]))
            : [...$this->openedBars, $row];

        // Nothing above the bar changes, so it stays where it is on screen, and not the caret.
        $top = $this->viewport->top;
        $this->arrange();
        $this->viewport->scrollTo($top);
    }

    /**
     * The text of the line a side has on a row. A gap has none.
     */
    public function text(Side $side, int $row): string
    {
        $line = $this->editing->comparison->row($row)->line($side);

        return is_null($line) ? '' : $this->editing->comparison->document($side)->line($line)->text;
    }

    /**
     * Why a side could not be read, or null.
     */
    public function error(Side $side): ?string
    {
        return $this->errors[$side->name] ?? null;
    }

    public function notify(?string $notice): void
    {
        $this->notice = $notice;
    }

    /**
     * Ask for something to be done away from the window. Whoever does it hears of it when the workspace
     * is told that the tab changed.
     */
    public function ask(TextWork $work): void
    {
        $this->wanted = $work;
    }

    /**
     * Ask for a side to be read again in an encoding, or with null in the one its bytes show.
     */
    public function askToReadAs(Side $side, ?Encoding $encoding): void
    {
        $this->toRead[$side->name] = $this->editing->file($side)->readAs($encoding);
        $this->ask(TextWork::reload($side));
    }

    /**
     * The file of a side that is to be read again, with the encoding it is to be read in.
     */
    public function takeToRead(Side $side): TextFile
    {
        $file = $this->toRead[$side->name] ?? $this->editing->file($side);
        unset($this->toRead[$side->name]);

        return $file;
    }

    /**
     * Begin what was asked for.
     */
    public function begin(): TextWork
    {
        [$this->doing, $this->wanted] = [$this->wanted, null];

        return $this->doing;
    }

    /**
     * What was begun is over. `goOn()` then does what had to wait for it.
     */
    public function finish(?float $seconds = null): void
    {
        $this->doing = null;
        $this->seconds = $seconds ?? $this->seconds;
    }

    /**
     * Whether something is being done to it, or about to be, that an edit would spoil.
     */
    public function isBusy(): bool
    {
        return ! is_null($this->doing) || ! is_null($this->wanted);
    }

    /**
     * Do something to the texts now, or in its turn once what is being done is over.
     *
     * @param  Closure(): void  $act
     */
    public function whenFree(Closure $act): void
    {
        if ($this->isBusy() || $this->isHolding()) {
            $this->held[] = $act;
        } else {
            $act();
        }
    }

    /**
     * Whether something waits for its turn. What comes after it has to wait too.
     */
    public function isHolding(): bool
    {
        return $this->held !== [];
    }

    /**
     * Do what had to wait, until it asks for something that the rest has to wait for again.
     */
    public function goOn(): void
    {
        while (! $this->isBusy() && ! is_null($act = array_shift($this->held))) {
            $act();
        }
    }

    /**
     * The files could not be opened, for a side or for both.
     */
    public function fail(?string $left, ?string $right): void
    {
        $this->errors = array_filter([Side::LEFT->name => $left, Side::RIGHT->name => $right], fn (?string $error) => ! is_null($error));
    }

    /**
     * Take how much of a line fits below both sides, in points, and hold on to the wider of the two lines
     * that are shown there.
     */
    public function seeDetails(float $across): void
    {
        $row = $this->selection?->row;
        $columns = is_null($row) ? 0.0 : new Ruler(tabStop: $this->ruler->tabStop)->widest(array_map(
            fn (Side $side) => $this->text($side, $row),
            Side::cases(),
        ));

        // The mark of the line's ending comes after it.
        $this->detailsAcross->hold(($columns + 2) * $this->ruler->cell, $across);
    }

    private function holdAcross(?float $seen = null): void
    {
        // A column is left over at the end, for the caret.
        $this->across->hold(($this->columns + 1) * $this->ruler->cell, $seen);
    }

    private function measureLines(): void
    {
        $ruler = new Ruler(tabStop: $this->ruler->tabStop);
        $comparison = $this->editing->comparison;
        $this->columns = max($comparison->left->widest($ruler), $comparison->right->widest($ruler));
    }
}
