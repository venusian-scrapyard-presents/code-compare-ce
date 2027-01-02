<?php

namespace App\Workspace;

use App\Text\Editing\EditableComparison;
use App\Text\Editing\Position;
use App\Text\LineResult;
use App\Text\ReadOnlyDocument;
use App\Text\Searching\Pattern;
use App\Text\Side;
use App\Text\Viewing\Viewpoint;
use Closure;

/**
 * What the keyboard, the copy buttons and the commands do to the texts of a comparison, at its caret and
 * its selection.
 *
 * What is done while the texts are being read or aligned is held and done after it. A side that cannot be
 * edited says why in the notice. Whoever calls this tells the workspace that the tab changed.
 */
class TextEditor
{
    private readonly TextBrowser $browser;

    public function __construct(
        private readonly Workspace $workspace,
        private readonly Tab $tab,
        private readonly Clipboard $clipboard,
        private readonly Questions $questions,
    ) {
        $this->browser = new TextBrowser($workspace, $tab);
    }

    // Typing. While whole lines are selected with Full Edit off, nothing is typed.

    public function type(string $typed): void
    {
        $this->typing(fn (EditableComparison $editing, Side $side, Position $at, ?Position $until) => $editing->insert($side, $at, $typed, $until), isInLine: true);
    }

    public function newLine(): void
    {
        $this->typing(fn (EditableComparison $editing, Side $side, Position $at, ?Position $until) => $editing->breakLine($side, $at, $until));
    }

    /**
     * Put a tab in, or indent the lines when several are selected.
     */
    public function tab(): void
    {
        if (count($this->selectedRows()) > 1) {
            $this->indent();

            return;
        }

        $this->typing(fn (EditableComparison $editing, Side $side, Position $at, ?Position $until) => $editing->tab($side, $at, $until), isInLine: true);
    }

    public function insertLineBefore(): void
    {
        $this->atCaret(fn (EditableComparison $editing, Side $side, Position $at) => $editing->insertLineBefore($side, $at));
    }

    public function insertLineAfter(): void
    {
        $this->atCaret(fn (EditableComparison $editing, Side $side, Position $at) => $editing->insertLineAfter($side, $at));
    }

    // Deleting. Each of these but Delete Line and Delete Word takes out the selection when there is one.

    public function deleteBackward(): void
    {
        $this->deleting(fn (EditableComparison $editing, Side $side, Position $at) => $editing->deleteBefore($side, $at), isInLine: true);
    }

    public function deleteForward(): void
    {
        $this->deleting(fn (EditableComparison $editing, Side $side, Position $at) => $editing->deleteAfter($side, $at), isInLine: true);
    }

    public function deleteToWordStart(): void
    {
        $this->deleting(fn (EditableComparison $editing, Side $side, Position $at) => $editing->deleteToWordStart($side, $at), isInLine: true);
    }

    public function deleteToWordEnd(): void
    {
        $this->deleting(fn (EditableComparison $editing, Side $side, Position $at) => $editing->deleteToWordEnd($side, $at), isInLine: true);
    }

    public function deleteToLineStart(): void
    {
        $this->deleting(fn (EditableComparison $editing, Side $side, Position $at) => $editing->deleteToLineStart($side, $at), isInLine: true);
    }

    public function deleteToLineEnd(): void
    {
        $this->deleting(fn (EditableComparison $editing, Side $side, Position $at) => $editing->deleteToLineEnd($side, $at), isInLine: true);
    }

    public function deleteWord(): void
    {
        $this->atCaret(fn (EditableComparison $editing, Side $side, Position $at) => $editing->deleteWord($side, $at));
    }

    public function deleteLine(): void
    {
        $this->atCaret(fn (EditableComparison $editing, Side $side, Position $at) => $editing->deleteLine($side, $at));
    }

    /**
     * Delete the selection, and nothing when there is none.
     */
    public function delete(): void
    {
        $this->change($this->caretSide(), function (TextComparison $text): ?Position {
            return $text->selection->isEmpty() ? null : $this->takeOut($text, isCut: false);
        });
    }

    // The clipboard

    public function copy(): void
    {
        $text = $this->text();

        if (is_null($text->selection) || $text->selection->isEmpty()) {
            return;
        }

        $text->notify($this->clipboard->write($this->selectedText($text)) ? null : $this->notCopied());
    }

    /**
     * Put the selection on the clipboard and take it out. It stays when the clipboard did not take it.
     */
    public function cut(): void
    {
        $this->change($this->caretSide(), function (TextComparison $text): ?Position {
            if ($text->selection->isEmpty() || $this->isHoldingHiddenRows($text)) {
                return null;
            }

            if (! $this->clipboard->write($this->selectedText($text))) {
                $text->notify($this->notCopied());

                return null;
            }

            return $this->takeOut($text, isCut: true);
        });
    }

    /**
     * Put the text of the clipboard in, over the selection when there is one. Its rows are then aligned
     * away from the window, as part of the same step.
     */
    public function paste(): void
    {
        $this->change($this->caretSide(), function (TextComparison $text): ?Position {
            if ($this->isHoldingHiddenRows($text)) {
                return null;
            }

            $pasted = $this->clipboard->read();

            if (is_null($pasted) || $pasted === '') {
                $text->notify('There is no text on the clipboard.');

                return null;
            }

            [$at, $until] = $this->span($text, takesLineEnd: str_ends_with($pasted, "\n") || str_ends_with($pasted, "\r"));

            return $text->editing->paste($text->selection->side, $at, mb_scrub($pasted, 'UTF-8'), $until);
        });
    }

    // Replacing what was found

    /**
     * Replace what is selected when that is a match, with the caret after what was put in.
     *
     * @param  Closure(): void  $then  What to do after it, and also when it was no match.
     */
    public function replaceMatch(Pattern $pattern, Closure $then): void
    {
        $this->text()->whenFree(function () use ($pattern, $then): void {
            [[$row, $start], [$last, $end]] = $this->text()->selection->ends();
            $side = $this->caretSide();
            $replacement = $row !== $last || $this->text()->selection->isOfRows()
                ? null
                : $pattern->replacementOf($this->text()->text($side, $row), $start, $end);

            if (is_null($replacement)) {
                $then();

                return;
            }

            $this->change($side, fn (TextComparison $text) => $text->editing->replace($side, ...[...$this->span($text), $replacement]), then: $then);
        });
    }

    /**
     * Replace every match in some lines, in one step. Each keeps its row.
     *
     * @param  array<string, list<int>>  $lines  Their numbers in rising order, by the name of the side.
     * @param  Closure(): void  $then  What to do once they are replaced.
     */
    public function replaceMatches(Pattern $pattern, array $lines, Closure $then): void
    {
        $sides = array_values(array_filter(Side::cases(), fn (Side $side) => ($lines[$side->name] ?? []) !== []));

        if (! is_null($asked = array_find($sides, $this->hasToAskAbout(...)))) {
            $this->askAboutBinary($this->text(), $asked, fn () => $this->replaceMatches($pattern, $lines, $then));

            return;
        }

        $this->change($sides[0], function (TextComparison $text) use ($pattern, $lines): ?Position {
            $selection = $text->selection;
            $was = $text->text($selection->side, $selection->row);
            $text->editing->replaceAll($lines, $pattern->replaceIn(...));

            if ($selection->isOfRows()) {
                return null;
            }

            // The selection may have been a match, and the caret's place may be gone with one before it.
            $offset = $text->text($selection->side, $selection->row) === $was ? $selection->offset : 0;
            $selection->place($selection->side, $selection->row, $offset);

            return null;
        }, then: $then);
    }

    // Whole lines

    public function indent(): void
    {
        $this->shift(fn (EditableComparison $editing, Side $side, array $rows) => $editing->indent($side, $rows));
    }

    public function unindent(): void
    {
        $this->shift(fn (EditableComparison $editing, Side $side, array $rows) => $editing->unindent($side, $rows));
    }

    // Copying to the other side

    /**
     * The rows that would be copied across: the selected ones, or those of the section the caret is in.
     *
     * @return list<int>
     */
    public function rowsToCopy(): array
    {
        $text = $this->text();

        if (! $text->selection->isEmpty()) {
            return $this->selectedRows();
        }

        $section = $text->differences->sectionAt($text->selection->row);

        return is_null($section) ? [] : $text->rows->rows($section->from, $section->from + $section->count - 1);
    }

    /**
     * Copy the selected rows, or the section the caret is in, to the other side.
     *
     * @param  Side  $from  The side to copy from.
     */
    public function copyAcross(Side $from): void
    {
        $this->across($from, fn () => $this->rowsToCopy());
    }

    /**
     * Copy the row of the caret to the other side.
     */
    public function copyLineAcross(Side $from): void
    {
        $this->across($from, fn (TextComparison $text) => [$text->selection->row]);
    }

    /**
     * Press the copy button on a row of a gutter. Whether there was one is returned.
     */
    public function pressButton(Side $from, int $row): bool
    {
        if (is_null($this->text()->editing) || $this->text()->buttons()->rows($from, $row) === []) {
            return false;
        }

        $this->across($from, fn (TextComparison $text) => $text->buttons()->rows($from, $row));

        return true;
    }

    // The history

    public function undo(): void
    {
        $this->goThroughHistory(fn (EditableComparison $editing) => $editing->undo());
    }

    public function redo(): void
    {
        $this->goThroughHistory(fn (EditableComparison $editing) => $editing->redo());
    }

    // Beneath

    /**
     * @param  Closure(EditableComparison, Side, Position, Position|null): Position  $make
     * @param  bool  $isInLine  Whether it stays within one line unless rows come or go.
     */
    private function typing(Closure $make, bool $isInLine = false): void
    {
        if (! $this->text()->display->fullEdit) {
            return;
        }

        $this->change($this->caretSide(), function (TextComparison $text) use ($make): ?Position {
            return $this->isHoldingHiddenRows($text) ? null : $make($text->editing, $text->selection->side, ...$this->span($text));
        }, $isInLine);
    }

    /**
     * @param  Closure(EditableComparison, Side, Position): Position  $make
     */
    private function atCaret(Closure $make): void
    {
        $this->change($this->caretSide(), fn (TextComparison $text) => $make(
            $text->editing,
            $text->selection->side,
            $text->selection->position($text->editing->comparison),
        ));
    }

    /**
     * Delete the selection, or without one from the caret to somewhere.
     *
     * @param  Closure(EditableComparison, Side, Position): Position  $make
     */
    private function deleting(Closure $make, bool $isInLine): void
    {
        if (! ($this->text()->selection?->isEmpty() ?? true)) {
            $this->delete();
        } elseif ($this->text()->display->fullEdit) {
            $this->change($this->caretSide(), fn (TextComparison $text) => $make(
                $text->editing,
                $text->selection->side,
                $text->selection->position($text->editing->comparison),
            ), $isInLine);
        }
    }

    /**
     * Take the selection out, whole rows or characters.
     */
    private function takeOut(TextComparison $text, bool $isCut): ?Position
    {
        [$editing, $side] = [$text->editing, $text->selection->side];

        if ($text->selection->isOfRows()) {
            $rows = $this->selectedRows();

            return $isCut ? $editing->cutRows($side, $rows) : $editing->deleteRows($side, $rows);
        }

        if ($this->isHoldingHiddenRows($text)) {
            return null;
        }

        [$at, $until] = $this->span($text);

        return $isCut ? $editing->cut($side, $at, $until) : $editing->delete($side, $at, $until);
    }

    /**
     * Indent or unindent the lines with something selected, or the caret's. What is selected stays so.
     *
     * @param  Closure(EditableComparison, Side, list<int>): bool  $make
     */
    private function shift(Closure $make): void
    {
        $this->change($this->caretSide(), function (TextComparison $text) use ($make): null {
            $selection = $text->selection;
            $isAtCaret = $selection->isEmpty();
            $rows = $isAtCaret ? [$selection->row] : $this->selectedRows();
            [[$firstRow, $first], [$lastRow, $last]] = $selection->ends();
            $lengths = array_map(fn (int $row) => strlen($text->text($selection->side, $row)), [$firstRow, $lastRow]);

            if (! $make($text->editing, $selection->side, $rows) || $selection->isOfRows()) {
                return null;
            }

            // A place in a line goes along with its characters. A selection from the very start keeps it.
            $moved = fn (int $row, int $offset, int $length) => ! in_array($row, $rows, true) || ($offset === 0 && ! $isAtCaret)
                ? $offset
                : max(0, $offset + strlen($text->text($selection->side, $row)) - $length);
            $ends = [[$firstRow, $moved($firstRow, $first, $lengths[0])], [$lastRow, $moved($lastRow, $last, $lengths[1])]];

            if ([$selection->row, $selection->offset] !== [$lastRow, $last]) {
                $ends = array_reverse($ends);
            }

            $selection->select($selection->side, ...$ends[0], ...$ends[1]);

            return null;
        });
    }

    /**
     * @param  Closure(TextComparison): list<int>  $rows
     */
    private function across(Side $from, Closure $rows): void
    {
        $this->change($from->other(), function (TextComparison $text) use ($from, $rows): ?Position {
            $rows = $rows($text);
            $leftOut = $this->hiddenDifferences($text, $rows);

            if (! $text->editing->copy($from, $rows)) {
                // A button is there for any selected row, so pressing it must not pass without a word.
                $text->notify($rows === [] ? null : 'The '.strtolower($from->other()->name).' side has the same there already.');

                return null;
            }

            if ($leftOut > 0) {
                $text->notify($leftOut === 1 ? 'One hidden line that differs was not copied.' : "{$leftOut} hidden lines that differ were not copied.");
            }

            // The caret goes to the first of them, or to what is there now when they disappeared.
            $row = max(0, min(min($rows), count($text->editing->comparison) - 1));
            $line = $text->editing->comparison->row($row)->line($text->selection->side);

            return is_null($line) ? Position::onGap($row) : Position::inLine($line);
        });
    }

    /**
     * How many rows that differ are hidden between the first of some rows and the last.
     *
     * @param  list<int>  $rows
     */
    private function hiddenDifferences(TextComparison $text, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        $count = 0;

        for ($row = min($rows); $row <= max($rows); $row++) {
            $result = $text->editing->comparison->row($row)->result;
            $count += $text->rows->has($row) || $result === LineResult::SAME ? 0 : 1;
        }

        return $count;
    }

    /**
     * @param  Closure(EditableComparison): mixed  $go  Gives the viewpoint kept with the step.
     */
    private function goThroughHistory(Closure $go): void
    {
        $this->text()->whenFree(function () use ($go): void {
            $text = $this->text();
            $rows = count($text->editing->comparison);
            $viewpoint = $go($text->editing);
            $text->notify(null);

            // The caret may stand on a row that is gone until it is put back.
            $text->selection->place($text->selection->side, min($text->selection->row, count($text->editing->comparison) - 1));
            $text->edited($rows);

            if ($viewpoint instanceof Viewpoint) {
                $text->returnTo($viewpoint);
            }

            $this->browser->revealCaret();
        });
    }

    /**
     * Do something that changes a side, once nothing else is being done to the texts and the user agrees
     * to edit a file that looks binary. An undo comes back to the caret and the scroll position of now.
     *
     * @param  Closure(TextComparison): (Position|null)  $make  Gives the place of the caret, or null when
     *                                                          the selection is right as it is.
     * @param  (Closure(): void)|null  $then  What to do after it, unless it was refused.
     */
    private function change(Side $side, Closure $make, bool $isInLine = false, ?Closure $then = null): void
    {
        if (is_null($this->text()->editing)) {
            return;
        }

        $this->text()->whenFree(function () use ($side, $make, $isInLine, $then): void {
            $text = $this->text();

            if ($this->hasToAskAbout($side)) {
                $this->askAboutBinary($text, $side, fn () => $this->change($side, $make, $isInLine, $then));

                return;
            }

            if ($this->make($text, $make, $isInLine) && ! is_null($then)) {
                $then();
            }
        });
    }

    /**
     * Whether a side looks binary, and the user has not agreed yet to edit it all the same.
     */
    private function hasToAskAbout(Side $side): bool
    {
        $text = $this->text();

        return $text->editing->comparison->document($side)->isBinary
            && ! isset($text->binariesAllowed[$side->name])
            && ! $text->editing->isReadOnly($side);
    }

    /**
     * @param  Closure(TextComparison): (Position|null)  $make
     * @return bool Whether it was done. A side that cannot be edited says why instead.
     */
    private function make(TextComparison $text, Closure $make, bool $isInLine): bool
    {
        $text->notify(null);
        $before = $text->viewpoint();
        $rows = count($text->editing->comparison);
        $lines = $this->countLines($text);

        try {
            $caret = $make($text);
        } catch (ReadOnlyDocument $refusal) {
            $text->notify($refusal->getMessage());

            return false;
        }

        if (! is_null($caret)) {
            $side = $text->selection->side;
            $row = $caret->isOnGap() ? min($caret->row, count($text->editing->comparison) - 1) : $text->editing->comparison->rowOf($side, $caret->line);
            $text->selection->place($side, $row, $caret->offset);
        }

        $text->edited($rows, $isInLine && $rows === count($text->editing->comparison) && $lines === $this->countLines($text));
        $this->browser->revealCaret();
        $text->editing->attach($before, $text->viewpoint());

        if (! is_null($text->editing->pasteAlignment())) {
            $text->ask(TextWork::ALIGN_PASTE);
        }

        return true;
    }

    /**
     * @return array{int, int}
     */
    private function countLines(TextComparison $text): array
    {
        return [count($text->editing->comparison->left), count($text->editing->comparison->right)];
    }

    /**
     * Ask once for each file, and go on when the user agrees.
     *
     * @param  Closure(): void  $goOn
     */
    private function askAboutBinary(TextComparison $text, Side $side, Closure $goOn): void
    {
        if ($this->questions->isAsking()) {
            return;
        }

        $name = basename($text->path($side));
        $question = new Question("Edit “{$name}” as text?", 'It looks like a binary file. Changing it as text can make it useless.', ['Edit', 'Cancel']);

        $this->questions->ask($question, function (int $answer) use ($text, $side, $goOn): void {
            if ($answer === 0 && $this->tab->content === $text) {
                $text->binariesAllowed[$side->name] = true;
                $goOn();
                $this->workspace->touch($this->tab);
            }
        });
    }

    /**
     * What typing takes the place of: the two ends of the selection, or the caret alone. Whole rows give
     * the group the caret is in, from the start of its first line to the end of its last.
     *
     * @param  bool  $takesLineEnd  Whether whole rows go with the ending of their last line.
     * @return array{Position, Position|null}
     */
    private function span(TextComparison $text, bool $takesLineEnd = false): array
    {
        $selection = $text->selection;
        $comparison = $text->editing->comparison;
        $side = $selection->side;
        $place = function (int $row, int $offset) use ($comparison, $side): Position {
            $line = $comparison->row($row)->line($side);

            return is_null($line) ? Position::onGap($row) : Position::inLine($line, $offset);
        };

        if ($selection->isEmpty()) {
            return [$selection->position($comparison), null];
        }

        if (! $selection->isOfRows()) {
            return array_map(fn (array $end) => $place(...$end), $selection->ends());
        }

        $rows = array_flip($this->selectedRows());
        [$first, $last] = [$selection->row, $selection->row];

        while (isset($rows[$first - 1])) {
            $first--;
        }

        while (isset($rows[$last + 1])) {
            $last++;
        }

        $lines = [$comparison->lineFrom($side, $first), $comparison->lineFrom($side, $last + 1)];

        if ($lines[0] === $lines[1]) {
            return [Position::onGap($first), null];
        }

        return [
            Position::inLine($lines[0]),
            $takesLineEnd && $lines[1] < count($comparison->document($side))
                ? Position::inLine($lines[1])
                : Position::inLine($lines[1] - 1, strlen($comparison->document($side)->line($lines[1] - 1)->text)),
        ];
    }

    /**
     * Whether a filter hides rows in the middle of the selected characters. Taking those out would change
     * lines the user does not see, so it is refused with a notice.
     */
    private function isHoldingHiddenRows(TextComparison $text): bool
    {
        if ($text->selection->isOfRows() || ! $this->hidesRows($text)) {
            return false;
        }

        $text->notify('There are hidden lines in the selection. Show all lines to change it.');

        return true;
    }

    private function hidesRows(TextComparison $text): bool
    {
        [[$from], [$to]] = $text->selection->ends();

        return count($text->rows->rows($from, $to)) < $to - $from + 1;
    }

    /**
     * The selected text for the clipboard, without what a filter hides.
     */
    private function selectedText(TextComparison $text): string
    {
        [$editing, $selection] = [$text->editing, $text->selection];

        if ($selection->isOfRows()) {
            return $editing->textOfRows($selection->side, $this->selectedRows());
        }

        if (! $this->hidesRows($text)) {
            return $editing->text($selection->side, ...$this->span($text));
        }

        $copied = '';

        foreach ($this->selectedRows() as $row) {
            [$from, $to] = $selection->partOf($selection->side, $row);
            $whole = $editing->textOfRows($selection->side, [$row]);
            $copied .= substr($whole, $from, is_null($to) ? null : $to - $from);
        }

        return $copied;
    }

    /**
     * @return list<int>
     */
    private function selectedRows(): array
    {
        return $this->text()->selection?->rows($this->text()->rows) ?? [];
    }

    private function notCopied(): string
    {
        return 'The clipboard did not take the text.';
    }

    private function caretSide(): Side
    {
        return $this->text()->selection?->side ?? Side::LEFT;
    }

    private function text(): TextComparison
    {
        return $this->tab->content;
    }
}
