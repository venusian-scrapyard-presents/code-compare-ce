<?php

namespace App\Workspace;

use App\Sessions\Session;
use App\Text\Editing\Words;
use App\Text\Searching\Hit;
use App\Text\Side;
use App\Text\Viewing\Ruler;

/**
 * What the pointer and the keyboard do to a text comparison, apart from the commands. Heights are counted
 * in rows from the top of the list, and places across a line in points from its start.
 *
 * Nothing here changes a text; that is for the TextEditor.
 */
class TextBrowser
{
    /** What a drag goes on selecting by. */
    private TextUnit $unit = TextUnit::CHARACTERS;

    /** @var array{array{int, int}, array{int, int}} The two ends of the word or section a drag began with. */
    private array $grip = [[0, 0], [0, 0]];

    public function __construct(
        private readonly Workspace $workspace,
        private readonly Tab $tab,
    ) {}

    // The pointer

    /**
     * Press the button on a line: place the caret, or select the word there, or go on from the caret.
     */
    public function press(Side $side, float $height, float $x, int $clicks = 1, bool $extend = false, bool $toggle = false): void
    {
        $text = $this->moving();

        if (! $text->display->fullEdit) {
            $this->pressRow($side, $height, 1, $extend, $toggle);

            return;
        }

        if (is_null($row = $text->rows?->rowNear($height))) {
            return;
        }

        $offset = $text->ruler->offsetAt($text->text($side, $row), $x);
        $this->unit = TextUnit::CHARACTERS;

        if ($extend && $side === $text->selection->side) {
            $text->selection->extendTo($row, $offset);
        } elseif ($clicks % 2 === 0) {
            [$start, $end] = $this->wordAt($side, $row, $x);
            $this->unit = TextUnit::WORDS;
            $this->grip = [[$row, $start], [$row, $end]];
            $text->selection->select($side, $row, $start, $row, $end);
        } else {
            $text->selection->place($side, $row, $offset);
        }

        $this->revealCaret();
    }

    /**
     * Press the button in the gutter: select the row, or its section with a second click.
     *
     * @param  bool  $toggle  Adds the row to those selected, or takes it out.
     */
    public function pressRow(Side $side, float $height, int $clicks = 1, bool $extend = false, bool $toggle = false): void
    {
        $text = $this->moving();

        if (is_null($row = $text->rows?->rowNear($height))) {
            return;
        }

        $this->unit = TextUnit::ROWS;

        if ($clicks % 2 === 0 && ! is_null($section = $this->sectionRows($row))) {
            // Its last row may be far away, and the list stays where the pointer is.
            $this->unit = TextUnit::SECTIONS;
            $this->grip = [[$section[0], 0], [array_last($section), 0]];
            $text->selection->selectRows($side, $section);

            return;
        }

        if ($toggle) {
            $text->selection->toggleRow($side, $row);
        } elseif ($extend && $side === $text->selection->side) {
            $this->extendRowsTo($row);
        } else {
            $text->selection->selectRows($side, [$row]);
        }

        $this->revealCaret();
    }

    /**
     * Go on from a press with the button held.
     */
    public function drag(float $height, float $x): void
    {
        $text = $this->text();
        $selection = $text->selection;

        if (is_null($row = $text->rows?->rowNear($height))) {
            return;
        }

        if ($this->unit === TextUnit::CHARACTERS) {
            $selection->extendTo($row, $text->ruler->offsetAt($text->text($selection->side, $row), $x));
        } elseif ($this->unit === TextUnit::WORDS) {
            [$start, $end] = $this->wordAt($selection->side, $row, $x);
            $isBefore = [$row, $start] < $this->grip[0];
            [$anchor, $caret] = $isBefore ? [$this->grip[1], $start] : [$this->grip[0], max($end, $row === $this->grip[1][0] ? $this->grip[1][1] : 0)];
            $selection->select($selection->side, ...[...$anchor, $row, $caret]);
        } elseif ($this->unit === TextUnit::ROWS) {
            $this->extendRowsTo($row);
        } else {
            $section = $this->sectionRows($row) ?? [$row];
            [$first, $last] = [min($this->grip[0][0], $section[0]), max($this->grip[1][0], array_last($section))];
            $rows = $text->rows->rows($first, $last);
            $selection->selectRows($selection->side, $row < $this->grip[0][0] ? array_reverse($rows) : $rows);
        }

        $this->revealCaret();
    }

    /**
     * Press the button for a menu. A selection the place belongs to stays; otherwise it is a press.
     */
    public function pressForMenu(Side $side, float $height, float $x, bool $isInGutter): void
    {
        $text = $this->moving();

        if (is_null($row = $text->rows?->rowNear($height))) {
            return;
        }

        $offset = $isInGutter ? 0 : $text->ruler->offsetAt($text->text($side, $row), $x);

        if (! $text->selection->covers($side, $row, $offset)) {
            $isInGutter ? $this->pressRow($side, $height) : $this->press($side, $height, $x);
        }
    }

    // The keyboard

    /**
     * Go one character to the left, or to the start of a selection.
     *
     * @param  bool  $byWord  Goes to where the word there starts.
     */
    public function left(bool $extend = false, bool $byWord = false): void
    {
        $this->go($extend, function (TextComparison $text, int $row, int $offset) use ($extend, $byWord): array {
            if (! $extend && ! $byWord && ! $text->selection->isEmpty()) {
                return $text->selection->ends()[0];
            }

            if ($offset === 0) {
                $above = $text->rows->step($row, -1);

                return $above === $row ? [$row, 0] : [$above, strlen($this->line($above))];
            }

            $line = $this->line($row);

            return [$row, $this->stay($line, $byWord ? Words::startBefore($line, $offset) : Words::characterBefore($line, $offset))];
        });
    }

    /**
     * Go one character to the right, or to the end of a selection.
     *
     * @param  bool  $byWord  Goes to where the word there ends.
     */
    public function right(bool $extend = false, bool $byWord = false): void
    {
        $this->go($extend, function (TextComparison $text, int $row, int $offset) use ($extend, $byWord): array {
            if (! $extend && ! $byWord && ! $text->selection->isEmpty()) {
                return $text->selection->ends()[1];
            }

            $line = $this->line($row);

            if ($offset >= strlen($line)) {
                $below = $text->rows->step($row, 1);

                return $below === $row ? [$row, $offset] : [$below, 0];
            }

            $next = $byWord ? Words::endAfter($line, $offset) : Words::characterAfter($line, $offset);

            return [$row, $this->stay($line, $next) < $next ? strlen($line) : $next];
        });
    }

    public function lineStart(bool $extend = false): void
    {
        $this->go($extend, fn (TextComparison $text, int $row) => [$row, 0]);
    }

    public function lineEnd(bool $extend = false): void
    {
        $this->go($extend, fn (TextComparison $text, int $row) => [$row, strlen($this->line($row))]);
    }

    public function documentStart(bool $extend = false): void
    {
        $this->go($extend, fn (TextComparison $text) => [$text->rows->nearest(0), 0]);
    }

    public function documentEnd(bool $extend = false): void
    {
        $this->go($extend, function (TextComparison $text): array {
            $last = $text->rows->nearest(PHP_INT_MAX);

            return [$last, strlen($this->line($last))];
        });
    }

    /**
     * Go a number of rows down, or up when it is negative. The caret keeps how far across it was.
     */
    public function move(int $rows, bool $extend = false): void
    {
        $text = $this->text();

        if (is_null($text->rows) || $text->rows->count() === 0) {
            return;
        }

        $this->moving();
        $selection = $text->selection;
        $from = ! $extend && ! $selection->isEmpty() && ! $selection->isOfRows() ? $selection->ends()[$rows < 0 ? 0 : 1] : [$selection->row, $selection->offset];
        $wanted = $selection->wantedX ?? $text->ruler->x($text->text($selection->side, $from[0]), $from[1]);
        $row = $text->rows->step($from[0], $rows);

        $this->put($row, $text->ruler->offsetAt($this->line($row), $wanted), $extend);
        $selection->wantedX = $wanted;
        $this->revealCaret();
    }

    /**
     * Go a page down, or up for -1.
     */
    public function page(int $direction, bool $extend = false): void
    {
        $this->move($direction * $this->text()->viewport->page(), $extend);
    }

    // Places to go to

    /**
     * Go over to a side, at the same height and as far across.
     */
    public function goTo(Side $side): void
    {
        $text = $this->text();
        $selection = $text->selection;

        if (is_null($selection) || $side === $selection->side) {
            return;
        }

        $this->moving();
        $x = $text->ruler->x($this->line($selection->row), $selection->offset);
        $text->display->fullEdit
            ? $selection->place($side, $selection->row, $text->ruler->offsetAt($text->text($side, $selection->row), $x))
            : $selection->selectRows($side, [$selection->row]);
        $this->revealCaret();
    }

    /**
     * Go to a row from afar, or to the nearest that is shown. It is then three rows below the top.
     */
    public function jump(int $row): void
    {
        $text = $this->moving();

        if (! is_null($row = $text->rows?->nearest($row))) {
            $this->put($row, 0);
            $text->viewport->scrollTo($text->rows->topOf($row) - 3);
        }
    }

    /**
     * Select the next section of differences, or the one before for -1. Says so when there is none.
     */
    public function goToSection(int $direction): void
    {
        $text = $this->moving();
        $selection = $text->selection;
        $from = $selection->isEmpty() ? $selection->row : $selection->ends()[$direction > 0 ? 1 : 0][0];
        $section = $text->differences->nextSection($from, $direction, $text->rows);

        if (is_null($section)) {
            $this->sayNoMore($direction);

            return;
        }

        // The caret is on its first row.
        $selection->selectRows($selection->side, array_reverse($text->rows->rows($section->from, $section->from + $section->count - 1)));
        $this->showRows($section->from, $section->from + $section->count - 1);
        $text->across->scrollTo(0.0);
    }

    /**
     * Put the caret at the next piece of text that differs, or at the one before for -1.
     */
    public function goToDifference(int $direction): void
    {
        $text = $this->moving();
        $selection = $text->selection;
        [$row, $offset] = $selection->ends()[$direction > 0 ? 1 : 0];

        // With whole rows selected the search leaves them.
        if (($selection->isOfRows() || ! $text->display->fullEdit) && $direction > 0) {
            $offset = PHP_INT_MAX;
        }

        $piece = $text->differences->nextPiece($selection->side, $row, $offset, $direction, $text->rows);

        if (is_null($piece)) {
            $this->sayNoMore($direction);

            return;
        }

        $this->put(...$piece);
        $this->showRows($piece[0], $piece[0]);
        $this->showAcross($text->ruler->x($this->line($piece[0]), $piece[1]));
    }

    /**
     * Select what a search found, or its whole row while lines are selected whole.
     */
    public function goToMatch(Hit $hit): void
    {
        $text = $this->moving();
        $row = $text->editing->comparison->rowOf($hit->side, $hit->line);

        $text->display->fullEdit
            ? $text->selection->select($hit->side, $row, $hit->start, $row, $hit->end)
            : $text->selection->selectRows($hit->side, [$row]);
        $this->showRows($row, $row);
        $this->showAcross($text->ruler->x($this->line($row), $hit->start));
    }

    /**
     * Go to a line of a side by its number in the file, and to a column of it as it is seen. Says so when a filter
     * hides the line.
     *
     * @param  int  $line  From 1, as the column.
     */
    public function goToLine(Side $side, int $line, int $column = 1): void
    {
        $text = $this->moving();
        $row = $text->editing->comparison->rowOf($side, $line - 1);

        if (! $text->rows->has($row)) {
            $text->notify('Line '.number_format($line).' is hidden. Show all lines to go to it.');

            return;
        }

        $offset = new Ruler(tabStop: $text->ruler->tabStop)->offsetAt($text->text($side, $row), (float) ($column - 1));
        $text->display->fullEdit ? $text->selection->place($side, $row, $offset) : $text->selection->selectRows($side, [$row]);
        $this->showRows($row, $row);
        $this->showAcross($text->ruler->x($this->line($row), $offset));
    }

    /**
     * Select every shown line of the current side, and leave the list where it is.
     */
    public function selectAll(): void
    {
        $rows = $this->text()->rows->rows();

        if ($rows) {
            $this->text()->selection->selectRows($this->text()->selection->side, $rows);
        }
    }

    /**
     * Select the section the caret is in.
     */
    public function selectSection(): void
    {
        $selection = $this->text()->selection;

        if (! is_null($section = $this->sectionRows($selection->row))) {
            $selection->selectRows($selection->side, array_reverse($section));
        }
    }

    /**
     * Change between selecting characters and selecting whole lines.
     */
    public function switchFullEdit(): void
    {
        $text = $this->text();
        $text->show($text->display->with(fullEdit: ! $text->display->fullEdit));

        if (! is_null($selection = $text->selection)) {
            $this->put($selection->row, $text->display->fullEdit ? $selection->offset : 0);
        }
    }

    // The files

    /**
     * Compare another file on one side. The file there now is read again.
     */
    public function compare(Side $side, string $path): void
    {
        $text = $this->text();
        $path = Session::typedPath($path);

        $this->compareBoth(
            $side === Side::LEFT ? $path : $text->session->left,
            $side === Side::RIGHT ? $path : $text->session->right,
        );
    }

    /**
     * Take what was dropped on a side: one file for that side, or two for both. Anything else is refused
     * with a notice.
     *
     * @param  list<string>  $paths
     */
    public function drop(Side $side, array $paths): void
    {
        $files = array_filter($paths, is_file(...));

        if (count($files) !== count($paths) || ! in_array(count($paths), [1, 2], true)) {
            $this->text()->notify('Drop one file to compare it on that side, or two to compare them with each other.');
            $this->workspace->touch($this->tab);
        } elseif (count($paths) === 2) {
            $this->compareBoth(Session::path($paths[0]), Session::path($paths[1]));
        } else {
            $this->compare($side, $paths[0]);
        }
    }

    private function compareBoth(string $left, string $right): void
    {
        $text = $this->text();
        $text->notify(null);

        if ($text->session->left === $left && $text->session->right === $right) {
            $text->ask(TextWork::READ);
            $this->workspace->touch($this->tab);

            return;
        }

        $this->workspace->changeSession($this->tab, Session::text($left, $right, $text->session->settings));
    }

    // Beneath

    /**
     * Move the caret to where a step from its place leads. While lines are selected whole, only its row
     * counts.
     *
     * @param  callable(TextComparison, int, int): array{int, int}  $to
     */
    private function go(bool $extend, callable $to): void
    {
        $text = $this->text();

        if (is_null($text->rows) || $text->rows->count() === 0) {
            return;
        }

        $this->moving();
        [$row, $offset] = $to($text, $text->selection->row, $text->selection->offset);
        $this->put($row, $offset, $extend);
        $this->revealCaret();
    }

    private function put(int $row, int $offset, bool $extend = false): void
    {
        $text = $this->text();
        $selection = $text->selection;

        if (! $text->display->fullEdit) {
            $extend ? $this->extendRowsTo($row) : $selection->selectRows($selection->side, [$row]);
        } elseif ($extend && ! $selection->isOfRows()) {
            $selection->extendTo($row, $offset);
        } elseif ($extend) {
            $this->extendRowsTo($row);
        } else {
            $selection->place($selection->side, $row, $offset);
        }
    }

    /**
     * Have the last group of rows go from the row it began with to another.
     */
    private function extendRowsTo(int $row): void
    {
        $text = $this->text();
        $selection = $text->selection;
        $from = $selection->isOfRows() ? $selection->anchorRow() : $selection->row;
        $rows = $text->rows->rows(min($from, $row), max($from, $row));
        $rows = $row < $from ? array_reverse($rows) : $rows;

        $selection->isOfRows() ? $selection->extendRows($rows) : $selection->selectRows($selection->side, $rows);
    }

    /**
     * @return list<int>|null The shown rows of the section a row is in.
     */
    private function sectionRows(int $row): ?array
    {
        $section = $this->text()->differences->sectionAt($row);

        return is_null($section) ? null : ($this->text()->rows->rows($section->from, $section->from + $section->count - 1) ?: null);
    }

    /**
     * The word, the run of spaces or the symbol under a place.
     *
     * @return array{int, int}
     */
    private function wordAt(Side $side, int $row, float $x): array
    {
        $line = $this->text()->text($side, $row);
        $offset = $this->text()->ruler->offsetAt($line, $x);

        // The nearest place between two characters can be the one after the character pointed at.
        return Words::under($line, $this->text()->ruler->x($line, $offset) > $x ? Words::characterBefore($line, $offset) : $offset);
    }

    /**
     * The end of what is laid out of a very long line, for a position in the rest of it.
     */
    private function stay(string $line, int $offset): int
    {
        $last = array_last($this->text()->ruler->stretches($line));

        return is_null($last) ? 0 : min($offset, $last->end);
    }

    /**
     * The line the current side has on a row.
     */
    private function line(int $row): string
    {
        return $this->text()->text($this->text()->selection->side, $row);
    }

    /**
     * The comparison, about to have its caret or selection moved. The notice has been read by then, and
     * what is typed next is undone by itself.
     */
    private function moving(): TextComparison
    {
        $text = $this->text();
        $text->notify(null);
        $text->editing?->endRun();

        return $text;
    }

    /**
     * Scroll no further than it takes to show the caret.
     */
    public function revealCaret(): void
    {
        $text = $this->text();
        $top = $text->rows->topOf($text->selection->row);

        if (is_null($top)) {
            return;
        }

        $text->viewport->revealSpan($top, $top + 1);

        if (! $text->selection->isOfRows()) {
            $x = $text->ruler->x($this->line($text->selection->row), $text->selection->offset);
            $text->across->revealSpan(max(0.0, $x - 2 * $text->ruler->cell), $x + 2 * $text->ruler->cell);
        }
    }

    /**
     * Scroll to some rows unless they can be seen, with three more above and below. The first is then
     * three rows below the top.
     */
    private function showRows(int $first, int $last): void
    {
        $text = $this->text();
        $view = $text->viewport;
        $from = max(0.0, $text->rows->topOf($first) - 3);
        $to = min($text->rows->height(), ($text->rows->topOf($last) ?? $text->rows->topOf($first)) + 4);

        if ($from < $view->top || $to > $view->top + $view->seen) {
            $view->scrollTo($from);
        }
    }

    /**
     * Scroll sideways to a place unless it can be seen. It is then in the middle.
     */
    private function showAcross(float $x): void
    {
        $across = $this->text()->across;

        if ($x < $across->top || $x + $this->text()->ruler->cell > $across->top + $across->seen) {
            $across->scrollTo($x - $across->seen / 2);
        }
    }

    private function sayNoMore(int $direction): void
    {
        $this->text()->notify($direction > 0 ? 'There are no more differences below.' : 'There are no more differences above.');
    }

    /**
     * What the tab shows now, which is another comparison once a file was changed.
     */
    private function text(): TextComparison
    {
        return $this->tab->content;
    }
}
