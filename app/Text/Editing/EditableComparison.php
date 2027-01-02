<?php

namespace App\Text\Editing;

use App\Text\Alignment\Block;
use App\Text\Comparison;
use App\Text\Document;
use App\Text\Encoding;
use App\Text\Line;
use App\Text\ReadOnlyDocument;
use App\Text\RowRange;
use App\Text\Saving\FileChange;
use App\Text\Saving\FileWriter;
use App\Text\Saving\PairSource;
use App\Text\Saving\SaveFailed;
use App\Text\Saving\SaveOutcome;
use App\Text\Saving\TextFile;
use App\Text\Saving\TextPair;
use App\Text\Settings;
use App\Text\Side;
use App\Text\UnwritableText;
use InvalidArgumentException;
use LogicException;

/**
 * Two files being edited side by side: their documents, the rows they share, one history for both,
 * and what has been saved. Every change of text or rows goes through it, so these always agree.
 *
 * Commands take places and rows, since the caret and the selection are the caller's. A command that
 * types or deletes gives back where the caret goes. By the time a command returns, every row it
 * changed has been compared again. A command that changes nothing leaves no step behind.
 *
 * Commands throw `ReadOnlyDocument` on a side that cannot be edited.
 */
class EditableComparison
{
    /** The documents and rows as they are. Recompare and reload put another one here. */
    public private(set) Comparison $comparison;

    private EditedSide $left;

    private EditedSide $right;

    private readonly History $history;

    /** Counts up with every change of text or rows, undo and redo included. */
    private int $state = 0;

    /** The step the last command made or went on with, or null when it changed nothing. */
    private ?Step $latest = null;

    /** The rows of a paste that can still be aligned: those of the last thing that happened. */
    private ?RowRange $pasted = null;

    /**
     * @param  EditingAids  $aids  May be replaced at any time, when a setting changes.
     * @param  bool  $isGrowing  Whether rows are still being found. It can be shown then, and not be edited.
     */
    public function __construct(
        TextPair $pair,
        public EditingAids $aids = new EditingAids,
        public readonly bool $isGrowing = false,
    ) {
        $this->history = new History;
        $this->take($pair);
    }

    // Typing

    /**
     * Type text, over a selection when its other end is given. The text may hold line breaks, which
     * stay as they are. Characters typed one after another are one step.
     */
    public function insert(Side $side, Position $at, string $text, ?Position $until = null): Position
    {
        $lines = $this->linesOf($text);

        return $this->put(StepName::INSERT, $side, $at, $until, fn () => $lines, isTyping: count($lines) < 2)->caret;
    }

    /**
     * Press Enter. The new line starts like the line above it, if that aid is on.
     */
    public function breakLine(Side $side, Position $at, ?Position $until = null): Position
    {
        return $this->put(StepName::INSERT_LINE_BREAK, $side, $at, $until, function (Position $at) use ($side) {
            $indent = $this->aids->autoIndent ? EditingAids::leadingWhitespace($this->textBefore($side, $at)) : '';

            // On a gap the text makes a line of its own, so there is no line to break.
            return $at->isOnGap() ? [new Line($indent)] : [new Line(''), new Line($indent)];
        })->caret;
    }

    /**
     * Press Tab: a tab, or spaces to the next tab stop.
     */
    public function tab(Side $side, Position $at, ?Position $until = null): Position
    {
        return $this->put(StepName::INSERT, $side, $at, $until, function (Position $at) use ($side) {
            return [new Line($this->aids->tab($at->isOnGap() ? '' : $this->textBefore($side, $at)))];
        }, isTyping: true)->caret;
    }

    /**
     * Put text in at once. Its rows can then be aligned as part of the same step, with what
     * `pasteAlignment()` gives.
     */
    public function paste(Side $side, Position $at, string $text, ?Position $until = null): Position
    {
        $lines = $this->linesOf($text);
        $insertion = $this->put(StepName::PASTE, $side, $at, $until, fn () => $lines);

        if (! is_null($insertion->change)) {
            $from = $this->comparison->rowOf($side, $insertion->firstLine);
            $end = $this->comparison->rowOf($side, $insertion->lastLine) + 1;

            while ($end < count($this->comparison) && ! $this->comparison->row($end)->has($side)) {
                $end++;
            }

            $this->pasted = $end - $from > 1 ? new RowRange($from, $end - $from) : null;
        }

        return $insertion->caret;
    }

    public function insertLineBefore(Side $side, Position $at): Position
    {
        return $this->putLine(StepName::INSERT_LINE_BEFORE, $side, $at, 0);
    }

    public function insertLineAfter(Side $side, Position $at): Position
    {
        return $this->putLine(StepName::INSERT_LINE_AFTER, $side, $at, 1);
    }

    /**
     * Put text in the place of a match, given by its two ends.
     */
    public function replace(Side $side, Position $at, Position $until, string $text): Position
    {
        return $this->put(StepName::REPLACE, $side, $at, $until, fn () => $this->linesOf($text))->caret;
    }

    /**
     * Give lines of one side or of both another text, all in one step.
     *
     * @param  array<string, list<int>>  $lines  Their numbers in rising order, by the name of the side.
     * @param  callable(string): string  $rewrite
     * @return bool Whether anything changed.
     */
    public function replaceAll(array $lines, callable $rewrite): bool
    {
        $sides = array_values(array_filter(Side::cases(), fn (Side $side) => ($lines[$side->name] ?? []) !== []));

        if ($sides === []) {
            return false;
        }

        foreach ($sides as $side) {
            $step = $this->begin(StepName::REPLACE_ALL, $side);
        }

        $texts = $emptied = [];

        foreach ($sides as $side) {
            $document = $this->comparison->document($side);

            foreach ($lines[$side->name] as $number) {
                $was = $document->line($number)->text;
                $text = $rewrite($was);

                if ($text === $was) {
                    continue;
                }

                // Where endings are mixed, an empty line can change the ending above it, which takes more than another text.
                if ($text === '' && $document->isMixed()) {
                    $emptied[] = [$side, $this->comparison->rowOf($side, $number)];
                } else {
                    $texts[$side->name][$number] = $text;
                }
            }
        }

        $this->make($step, $texts === [] ? null : Rewriting::of($this->comparison, $texts));

        foreach ($emptied as [$side, $row]) {
            $this->make($step, $this->edits()->rewrite($side, [$row], fn () => ''));
        }

        return $this->finish($step);
    }

    // Deleting

    /**
     * Delete a selection, given by its two ends.
     */
    public function delete(Side $side, Position $one, Position $other): Position
    {
        return $this->takeOut(StepName::DELETE, $side, $one, $other);
    }

    /**
     * Delete a selection under the name Cut. `text()` gives what goes to the clipboard, and is
     * asked first.
     */
    public function cut(Side $side, Position $one, Position $other): Position
    {
        return $this->takeOut(StepName::CUT, $side, $one, $other);
    }

    /**
     * Press Backspace. At the start of a line it joins the line above. Right after the leading
     * whitespace it goes back to the indentation of a line above that has less, if that aid is on.
     */
    public function deleteBefore(Side $side, Position $at): Position
    {
        return $this->takeOutTo($side, $at, fn (string $text) => $this->unindentFrom($side, $at) ?? Words::characterBefore($text, $at->offset));
    }

    /**
     * Press Delete. At the end of a line it joins the line below.
     */
    public function deleteAfter(Side $side, Position $at): Position
    {
        return $this->takeOutTo($side, $at, fn (string $text) => Words::characterAfter($text, $at->offset), isForward: true);
    }

    /**
     * Delete the word, the run of whitespace or the symbol at a place.
     */
    public function deleteWord(Side $side, Position $at): Position
    {
        if ($at->isOnGap()) {
            return $this->nothing($side, $at);
        }

        [$start, $end] = Words::at($this->comparison->document($side)->line($at->line)->text, $at->offset);

        return $this->takeOut(StepName::DELETE, $side, Position::inLine($at->line, $start), Position::inLine($at->line, $end), $at);
    }

    /**
     * Delete back to where a word starts. At the start of a line it joins the line above.
     */
    public function deleteToWordStart(Side $side, Position $at): Position
    {
        return $this->takeOutTo($side, $at, fn (string $text) => Words::startBefore($text, $at->offset));
    }

    /**
     * Delete on to where a word ends. At the end of a line it joins the line below.
     */
    public function deleteToWordEnd(Side $side, Position $at): Position
    {
        return $this->takeOutTo($side, $at, fn (string $text) => Words::endAfter($text, $at->offset), isForward: true);
    }

    public function deleteToLineStart(Side $side, Position $at): Position
    {
        return $at->isOnGap()
            ? $this->nothing($side, $at)
            : $this->takeOut(StepName::DELETE_LINE_BEGIN, $side, Position::inLine($at->line), $at);
    }

    public function deleteToLineEnd(Side $side, Position $at): Position
    {
        return $at->isOnGap()
            ? $this->nothing($side, $at)
            : $this->takeOut(StepName::DELETE_LINE_END, $side, $at, Position::inLine(
                $at->line,
                strlen($this->comparison->document($side)->line($at->line)->text),
            ));
    }

    public function deleteLine(Side $side, Position $at): Position
    {
        return $at->isOnGap()
            ? $this->nothing($side, $at)
            : $this->takeRowsOut(StepName::DELETE_LINE, $side, [$this->comparison->rowOf($side, $at->line)]);
    }

    /**
     * Delete the lines of one side on some rows, such as a selected section.
     *
     * @param  list<int>  $rows
     */
    public function deleteRows(Side $side, array $rows): Position
    {
        return $this->takeRowsOut(StepName::DELETE, $side, $rows);
    }

    /**
     * The same under the name Cut. `textOfRows()` gives what goes to the clipboard.
     *
     * @param  list<int>  $rows
     */
    public function cutRows(Side $side, array $rows): Position
    {
        return $this->takeRowsOut(StepName::CUT, $side, $rows);
    }

    // Whole lines

    /**
     * Put one level of indentation before the lines on some rows. Empty lines stay empty.
     *
     * @param  list<int>  $rows
     * @return bool Whether anything changed.
     */
    public function indent(Side $side, array $rows): bool
    {
        $level = $this->aids->tab();

        return $this->rewrite(StepName::INDENT, $side, $rows, fn (string $text) => $text === '' ? '' : $level.$text);
    }

    /**
     * @param  list<int>  $rows
     * @return bool Whether anything changed.
     */
    public function unindent(Side $side, array $rows): bool
    {
        return $this->rewrite(StepName::UNINDENT, $side, $rows, $this->aids->unindented(...));
    }

    // Copying

    /**
     * Copy rows to the other side: the selected ones, or the caret's row alone.
     *
     * @param  Side  $from  The side to copy from.
     * @param  list<int>  $rows
     * @return bool Whether anything changed.
     */
    public function copy(Side $from, array $rows): bool
    {
        $step = $this->begin(StepName::COPY_TO_SIDE, $from->other());
        $this->make($step, new CopyAcross($this->comparison)->change($from, $rows));

        return $this->finish($step);
    }

    /**
     * Copy the difference section a row stands in to the other side.
     *
     * @param  bool  $ignoringUnimportant  As the view shows its sections.
     * @return bool Whether anything changed. A row that is no difference stands in no section.
     */
    public function copySection(Side $from, int $row, bool $ignoringUnimportant = false): bool
    {
        return $this->copy($from, $this->comparison->sectionAt($row, $ignoringUnimportant)?->rows() ?? []);
    }

    // Text for the clipboard

    /**
     * The text of a selection, given by its two ends, with the line endings in it.
     */
    public function text(Side $side, Position $one, Position $other): string
    {
        return $this->edits()->text($side, $one, $other);
    }

    /**
     * The lines of one side on some rows, each with its ending.
     *
     * @param  list<int>  $rows
     */
    public function textOfRows(Side $side, array $rows): string
    {
        $text = '';
        sort($rows);

        foreach ($rows as $row) {
            $number = $this->comparison->row($row)->line($side);
            $line = is_null($number) ? null : $this->comparison->document($side)->line($number);
            $text .= is_null($line) ? '' : $line->text.$line->ending->value;
        }

        return $text;
    }

    // Undo and redo

    public function canUndo(): bool
    {
        return ! is_null($this->history->last());
    }

    public function canRedo(): bool
    {
        return ! is_null($this->history->next());
    }

    public function undoName(): ?StepName
    {
        return $this->history->last()?->name;
    }

    public function redoName(): ?StepName
    {
        return $this->history->next()?->name;
    }

    /**
     * Take the last step back, on whichever side it was.
     *
     * @return mixed What was attached to it for the time before it.
     */
    public function undo(): mixed
    {
        $step = $this->history->undo();

        if (is_null($step)) {
            return null;
        }

        foreach (array_reverse($step->changes) as $change) {
            $change->revert($this->comparison);
        }

        $this->arrive($step->revisionsBefore);

        return $step->before;
    }

    /**
     * Make the step that was undone last again.
     *
     * @return mixed What was attached to it for the time after it.
     */
    public function redo(): mixed
    {
        $step = $this->history->redo();

        if (is_null($step)) {
            return null;
        }

        foreach ($step->changes as $change) {
            $change->apply($this->comparison);
        }

        $this->arrive($step->revisionsAfter);

        return $step->after;
    }

    /**
     * Keep a value of the caller's with the step the last command made, such as its caret and scroll
     * position before and after. When the command changed nothing this does nothing.
     */
    public function attach(mixed $before, mixed $after): void
    {
        $this->latest?->attach($before, $after);
    }

    /**
     * Say that the caret was moved by key or mouse, which ends a run of typing or deleting.
     */
    public function endRun(): void
    {
        $this->history->endRun();
    }

    // Aligning again

    /**
     * The rows of the paste that was just made, to be aligned again: from the start of the pasted
     * text to its end, and on over the gaps below it. Null when there is nothing to align, or when
     * something else has happened since.
     */
    public function pasteAlignment(): ?PendingAlignment
    {
        return is_null($this->pasted) ? null : $this->pending($this->pasted, $this->comparison->settings);
    }

    /**
     * The whole pair, to be aligned again as it is now, under other settings if any are given.
     */
    public function recomparison(?Settings $settings = null): PendingAlignment
    {
        return $this->pending(null, $settings ?? $this->comparison->settings);
    }

    /**
     * Take an alignment that was found. For a paste it becomes part of that step. For the whole
     * pair, edits stay and the history is cleared.
     *
     * @return bool False when text or rows have changed since it was asked for. Nothing is done then.
     */
    public function apply(FoundAlignment $found): bool
    {
        if ($found->state !== $this->state) {
            return false;
        }

        if (is_null($found->range)) {
            $this->arrange(Comparison::fromRuns($this->comparison->left, $this->comparison->right, $found->settings, $found->rows));

            return true;
        }

        $step = $this->history->last();
        $left = $this->comparison->lineFrom(Side::LEFT, $found->range->from);
        $right = $this->comparison->lineFrom(Side::RIGHT, $found->range->from);
        $draft = new Draft($this->comparison, $found->range->from, $found->range->count);

        $draft->arrange(array_map(fn (array $row) => [
            is_null($row[0]) ? null : $this->comparison->left->line($left + $row[0]),
            is_null($row[1]) ? null : $this->comparison->right->line($right + $row[1]),
        ], array_merge(...array_map(fn (Block $block) => $block->rows(), $found->blocks))));

        $this->make($step, $draft->change());
        $this->pasted = null;

        return true;
    }

    /**
     * Both files as they are to be read again: the paths, the encodings chosen for them and the
     * settings. `read()` on it can be called here or by a worker. A side whose file is still to be made
     * has an empty path, since there is nothing to read.
     */
    public function source(): PairSource
    {
        return new PairSource(
            $this->left->file->isNew() ? '' : $this->left->file->path,
            $this->right->file->isNew() ? '' : $this->right->file->path,
            $this->comparison->settings,
            $this->left->file->chosen,
            $this->right->file->chosen,
            $this->state,
            $this->left->saves + $this->right->saves,
        );
    }

    /**
     * Take both files as they were read again from `source()`. Edits and history are gone.
     *
     * @return bool False when text or rows have changed since it was asked for, or a side was saved
     *              since. Nothing is done then.
     */
    public function reload(TextPair $pair): bool
    {
        if ($pair->state !== $this->state || $pair->saves !== $this->left->saves + $this->right->saves) {
            return false;
        }

        $before = [$this->left, $this->right];
        $this->take($pair);

        foreach ([$this->left, $this->right] as $index => $side) {
            $side->allowsEditing = $before[$index]->allowsEditing;

            if ($side->file->path === '') {
                $side->placeAt($before[$index]->file->path);
            }
        }

        return true;
    }

    /**
     * Say where the file of a side is to be that has none. Saving makes it there, and nothing does before.
     */
    public function placeAt(Side $side, string $path): void
    {
        $this->side($side)->placeAt($path);
    }

    /**
     * One side, to be read from disk again and aligned with the other as it is now. `read()` on it
     * can be called here or by a worker.
     *
     * @param  TextFile|null  $file  The side's file with another encoding chosen for it, or null for the file
     *                               as it is.
     */
    public function sideReload(Side $side, ?TextFile $file = null): PendingReload
    {
        return new PendingReload(
            $side,
            $file ?? $this->side($side)->file,
            $this->comparison->document($side->other()),
            $this->comparison->settings,
            $this->state,
            $this->side($side)->saves,
        );
    }

    /**
     * Take one side as it was read again. Its edits are gone, and so is the history, whose steps
     * name lines that are no longer there. The other side keeps its text, saved or not.
     *
     * @return bool False when text or rows have changed since it was asked for, or the side was
     *              saved since. Nothing is done then.
     */
    public function applyReload(FinishedReload $reload): bool
    {
        $side = $this->side($reload->side);

        if ($reload->state !== $this->state || $reload->saves !== $side->saves) {
            return false;
        }

        $fresh = new EditedSide($reload->file);
        $fresh->allowsEditing = $side->allowsEditing;
        [$left, $right] = [$this->comparison->left, $this->comparison->right];

        if ($reload->side === Side::LEFT) {
            [$this->left, $left] = [$fresh, $reload->document];
        } else {
            [$this->right, $right] = [$fresh, $reload->document];
        }

        $this->arrange(Comparison::fromRuns($left, $right, $reload->settings, $reload->rows));

        return true;
    }

    // State

    /**
     * Say that the text a side was opened with is not what its file holds, as after a recovery.
     *
     * @param  list<int>  $lines  The numbers of the lines that the file does not have.
     */
    public function markUnsaved(Side $side, array $lines): void
    {
        $document = $this->comparison->document($side);
        $document->hold($lines);

        $this->side($side)->markUnsaved(array_map($document->line(...), $lines));
    }

    /**
     * A number for the text of a side as it is now. Another text has another number, and an undo brings
     * the number back with the text.
     */
    public function revision(Side $side): int
    {
        return $this->side($side)->revision;
    }

    /**
     * Whether a side has text to save.
     */
    public function isModified(Side $side): bool
    {
        return $this->side($side)->isModified();
    }

    /**
     * The sides that would lose text if the comparison were closed now.
     *
     * @return list<Side>
     */
    public function unsavedSides(): array
    {
        return array_values(array_filter(Side::cases(), $this->isModified(...)));
    }

    /**
     * What editing did to a line.
     */
    public function editState(Side $side, int $line): EditState
    {
        return $this->side($side)->marks->of($this->comparison->document($side)->line($line));
    }

    public function isReadOnly(Side $side): bool
    {
        return ! is_null($this->whyReadOnly($side));
    }

    /**
     * Why a side cannot be edited, as a sentence to show, or null when it can.
     */
    public function whyReadOnly(Side $side): ?string
    {
        return $this->side($side)->refusal($this->comparison->document($side))?->getMessage();
    }

    /**
     * Turn editing on or off for a side.
     */
    public function allowEditing(Side $side, bool $allow = true): void
    {
        $this->side($side)->allowsEditing = $allow;
    }

    /**
     * The path of a side's file. Saving under another name changes it.
     */
    public function path(Side $side): string
    {
        return $this->side($side)->file->path;
    }

    /**
     * A side's file as it was read or last saved: its path, and its size and time then.
     */
    public function file(Side $side): TextFile
    {
        return $this->side($side)->file;
    }

    /**
     * The lines of a side that are not unchanged, by their number.
     *
     * @return array<int, EditState>
     */
    public function editedLines(Side $side): array
    {
        return $this->side($side)->marks->among($this->comparison->document($side)->linesPutIn());
    }

    /**
     * Whether any line of a side may have another edit state than unchanged.
     */
    public function hasEdits(Side $side): bool
    {
        return ! $this->side($side)->marks->isClean();
    }

    // Files

    /**
     * Look whether something else changed a side's file since it was read or last saved. When the
     * file is gone the side has text to save, and a save makes the file again.
     */
    public function checkFile(Side $side): FileChange
    {
        return $this->side($side)->checkFile();
    }

    /**
     * Save a side to its file.
     *
     * @param  list<SaveOutcome>  $confirmed  The questions the user has said yes to.
     * @param  Encoding|null  $encoding  Another encoding to save in, which the side then keeps.
     *
     * @throws ReadOnlyDocument when the file holds bytes that could not be read
     * @throws UnwritableText when the encoding cannot hold every character
     * @throws SaveFailed when nothing can be written at the path
     */
    public function save(Side $side, array $confirmed = [], ?Encoding $encoding = null): SaveOutcome
    {
        $change = $this->checkFile($side);
        $isSameEncoding = is_null($encoding) || $encoding === $this->comparison->document($side)->encoding;

        if (! $this->isModified($side) && $isSameEncoding) {
            return SaveOutcome::NOT_MODIFIED;
        }

        return $this->write($side, $this->path($side), $change === FileChange::CHANGED, $confirmed, $encoding);
    }

    /**
     * Save a side under another path, which is its path from then on. A file that is already there
     * is replaced; asking about that is for whoever chose the path.
     *
     * @param  list<SaveOutcome>  $confirmed  As for `save()`.
     *
     * @throws ReadOnlyDocument
     * @throws UnwritableText
     * @throws SaveFailed
     */
    public function saveAs(Side $side, string $path, array $confirmed = [], ?Encoding $encoding = null): SaveOutcome
    {
        $changed = $path === $this->path($side) && $this->checkFile($side) === FileChange::CHANGED;

        return $this->write($side, $path, $changed, $confirmed, $encoding);
    }

    /**
     * @param  list<SaveOutcome>  $confirmed
     */
    private function write(Side $side, string $path, bool $hasChanged, array $confirmed, ?Encoding $encoding): SaveOutcome
    {
        $document = $this->comparison->document($side);

        if ($document->isReadOnly()) {
            throw ReadOnlyDocument::damagedAt($document->firstDamagedLine, $document->encoding);
        }

        $pieces = $document->pieces($encoding);

        if ($hasChanged && ! in_array(SaveOutcome::CHANGED_ON_DISK, $confirmed, true)) {
            return SaveOutcome::CHANGED_ON_DISK;
        }

        if (FileWriter::isProtected($path) && ! in_array(SaveOutcome::WRITE_PROTECTED, $confirmed, true)) {
            return SaveOutcome::WRITE_PROTECTED;
        }

        $stamp = FileWriter::write($path, $pieces);

        if (! is_null($encoding)) {
            $document->useEncoding($encoding);
        }

        $this->side($side)->saved(new TextFile($path, $stamp, $encoding ?? $this->side($side)->file->chosen), $document);
        $this->history->endRun();

        return SaveOutcome::SAVED;
    }

    // How a command is made

    private function take(TextPair $pair): void
    {
        if (! $this->isGrowing && ! $pair->comparison->isComplete()) {
            throw new InvalidArgumentException('A comparison can be edited once it has finished.');
        }

        $this->left = new EditedSide($pair->left);
        $this->right = new EditedSide($pair->right);

        foreach (Side::cases() as $side) {
            if ($this->path($side) === '') {
                $pair->comparison->document($side)->writeLike($pair->comparison->document($side->other()));
            }
        }

        $this->arrange($pair->comparison);
    }

    /**
     * Go on with other rows, which the steps so far know nothing of.
     */
    private function arrange(Comparison $comparison): void
    {
        $this->comparison = $comparison;
        $this->history->clear();
        $this->state++;
        $this->latest = $this->pasted = null;
    }

    private function side(Side $side): EditedSide
    {
        return $side === Side::LEFT ? $this->left : $this->right;
    }

    private function edits(): LineEdits
    {
        return new LineEdits($this->comparison);
    }

    /**
     * Start a command that edits a side.
     */
    private function begin(StepName $name, Side $side): Step
    {
        $this->latest = null;

        if ($this->isGrowing) {
            throw new LogicException('A comparison can be edited once it has finished.');
        }

        $refusal = $this->side($side)->refusal($this->comparison->document($side));

        if (! is_null($refusal)) {
            throw $refusal;
        }

        return new Step($name, $side, $this->revisions());
    }

    /**
     * Make a change and take it into a step.
     */
    private function make(Step $step, ?Undoable $change): void
    {
        if (is_null($change)) {
            return;
        }

        $change->apply($this->comparison);
        $this->state++;

        foreach (Side::cases() as $side) {
            if ($change->touches($side)) {
                $lines = $change->side($side);
                $kept = array_flip(array_map(spl_object_id(...), $lines->before));
                $stays = array_flip(array_map(spl_object_id(...), $lines->after));

                $this->side($side)->marks->made(array_filter($lines->after, fn (Line $line) => ! isset($kept[spl_object_id($line)])));
                $this->side($side)->marks->taken(array_filter($lines->before, fn (Line $line) => ! isset($stays[spl_object_id($line)])));
                $this->side($side)->revision = $this->state;
            }
        }

        $step->add($change, $this->revisions());
    }

    /**
     * End a command: its step goes into the history, unless it changed nothing.
     *
     * @param  Position|null  $from  Where the command was given, when it may go on with a run.
     * @param  Position|null  $caret  Where the next one has to be given to go on with this one.
     */
    private function finish(Step $step, ?Position $from = null, ?Position $caret = null): bool
    {
        if ($step->changes === []) {
            return false;
        }

        $step->goOnAt($caret);
        $this->latest = $this->history->record($step, $from);
        $this->pasted = null;

        return true;
    }

    /**
     * A command that ends with nothing to do. It is refused where any other edit would be.
     */
    private function nothing(Side $side, Position $at): Position
    {
        $this->begin(StepName::DELETE, $side);

        return $at;
    }

    /**
     * @param  callable(Position): list<Line>  $lines  The text to put in at the place it is given.
     */
    private function put(StepName $name, Side $side, Position $at, ?Position $until, callable $lines, bool $isTyping = false): Insertion
    {
        $step = $this->begin($name, $side);
        $start = $at;

        if (! is_null($until)) {
            [$change, $start] = $this->edits()->delete($side, $at, $until);
            $this->make($step, $change);
        }

        $lines = $lines($start);
        $insertion = $lines === []
            ? new Insertion(null, $start, 0, 0)
            : $this->edits()->insert($side, $start, $lines);

        $this->make($step, $insertion->change);
        $this->finish($step, $isTyping && is_null($until) ? $at : null, $isTyping ? $insertion->caret : null);

        return $insertion;
    }

    private function putLine(StepName $name, Side $side, Position $at, int $below): Position
    {
        $step = $this->begin($name, $side);
        $insertion = $at->isOnGap()
            ? $this->edits()->insert($side, $at, [new Line('')])
            : $this->edits()->insertLine($side, $at->line + $below);

        $this->make($step, $insertion->change);
        $this->finish($step);

        return $insertion->caret;
    }

    /**
     * @param  Position|null  $from  Where the command was given, when it is one that joins a run.
     */
    private function takeOut(StepName $name, Side $side, Position $one, Position $other, ?Position $from = null): Position
    {
        $step = $this->begin($name, $side);
        [$change, $caret] = $this->edits()->delete($side, $one, $other);

        $this->make($step, $change);
        $this->finish($step, $from, is_null($from) ? null : $caret);

        return $caret;
    }

    /**
     * Delete from a place to another in its line, or over the line's edge when it stands there.
     *
     * @param  callable(string): int  $to  The other offset, from the text of the line.
     */
    private function takeOutTo(Side $side, Position $at, callable $to, bool $isForward = false): Position
    {
        if ($at->isOnGap()) {
            return $this->nothing($side, $at);
        }

        $document = $this->comparison->document($side);
        $text = $document->line($at->line)->text;

        $other = match (true) {
            $this->edits()->offsetIn($side, $at) !== ($isForward ? strlen($text) : 0) => Position::inLine($at->line, $to($text)),
            $isForward && $at->line + 1 < count($document) => Position::inLine($at->line + 1),
            ! $isForward && $at->line > 0 => Position::inLine($at->line - 1, strlen($document->line($at->line - 1)->text)),
            default => $at,
        };

        return $this->takeOut(StepName::DELETE, $side, $at, $other, $at);
    }

    /**
     * @param  list<int>  $rows
     */
    private function takeRowsOut(StepName $name, Side $side, array $rows): Position
    {
        $step = $this->begin($name, $side);
        $first = $rows === [] ? 0 : $this->comparison->lineFrom($side, min($rows));

        $this->make($step, $this->edits()->remove($side, $rows));
        $this->finish($step);

        return Position::inLine(min($first, count($this->comparison->document($side)) - 1));
    }

    /**
     * @param  list<int>  $rows
     * @param  callable(string): string  $rewrite
     */
    private function rewrite(StepName $name, Side $side, array $rows, callable $rewrite): bool
    {
        $step = $this->begin($name, $side);
        $this->make($step, $this->edits()->rewrite($side, $rows, $rewrite));

        return $this->finish($step);
    }

    /**
     * @return list<Line> Nothing for no text.
     */
    private function linesOf(string $text): array
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException('Text to put in must be UTF-8.');
        }

        return $text === '' ? [] : Document::split($text);
    }

    /**
     * The text of a line up to a place in it. On a gap, all of the nearest line above.
     */
    private function textBefore(Side $side, Position $at): string
    {
        $document = $this->comparison->document($side);

        if ($at->isOnGap()) {
            $above = $this->comparison->lineFrom($side, $at->row) - 1;

            return $above < 0 ? '' : $document->line($above)->text;
        }

        return substr($document->line($at->line)->text, 0, $at->offset);
    }

    /**
     * Where backspace goes when it takes off a level of indentation: the caret stands right after
     * the leading whitespace, and there is less of it on a line above. Null when it does not.
     */
    private function unindentFrom(Side $side, Position $at): ?int
    {
        $document = $this->comparison->document($side);
        $whitespace = EditingAids::leadingWhitespace($document->line($at->line)->text);

        if (! $this->aids->backspaceUnindents || $at->offset !== strlen($whitespace)) {
            return null;
        }

        $column = $this->aids->column($whitespace);

        for ($above = $at->line - 1; $above >= 0; $above--) {
            $text = $document->line($above)->text;
            $level = $this->aids->column(EditingAids::leadingWhitespace($text));

            if (trim($text, " \t") !== '' && $level < $column) {
                return strlen($this->aids->cutTo($whitespace, $level));
            }
        }

        return null;
    }

    private function pending(?RowRange $range, Settings $settings): PendingAlignment
    {
        if (is_null($range)) {
            return new PendingAlignment($this->comparison->left, $this->comparison->right, $settings, null, $this->state);
        }

        $texts = function (Side $side) use ($range): array {
            $from = $this->comparison->lineFrom($side, $range->from);
            $end = $this->comparison->lineFrom($side, $range->from + $range->count);

            return iterator_to_array($this->comparison->document($side)->texts($from, $end - $from), false);
        };

        return new PendingAlignment($texts(Side::LEFT), $texts(Side::RIGHT), $settings, $range, $this->state);
    }

    /**
     * @return array{int, int}
     */
    private function revisions(): array
    {
        return [$this->left->revision, $this->right->revision];
    }

    /**
     * The comparison is in another state, by undo or redo.
     *
     * @param  array{int, int}  $revisions
     */
    private function arrive(array $revisions): void
    {
        [$this->left->revision, $this->right->revision] = $revisions;
        $this->state++;
        $this->latest = $this->pasted = null;
    }
}
