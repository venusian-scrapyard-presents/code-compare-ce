<?php

namespace App\Commands;

use App\Text\Editing\StepName;
use App\Text\Side;
use App\Workspace\Clipboard;
use App\Workspace\Questions;
use App\Workspace\Tab;
use App\Workspace\TabKind;
use App\Workspace\TextComparison;
use App\Workspace\TextEditor;
use App\Workspace\Workspace;
use Closure;

/**
 * The commands that change the texts of a comparison. A side that cannot be edited says why when one of
 * them is run on it.
 */
class TextEditCommands
{
    public function __construct(
        private readonly Clipboard $clipboard,
        private readonly Questions $questions,
    ) {}

    /**
     * @return list<Command>
     */
    public function all(): array
    {
        return [
            ...$this->standard(),
            ...$this->deleting(),
            ...$this->wholeLines(),
            ...$this->copyingAcross(),
        ];
    }

    /**
     * What an Edit menu has in every app. While a path has the keyboard these are not for the text.
     *
     * @return list<Command>
     */
    private function standard(): array
    {
        $hasSelection = fn (TextComparison $text) => $text->hasKeyboard && ! $text->selection->isEmpty();
        $step = fn (string $title, Closure $name) => fn (Workspace $workspace) => rtrim("{$title} ".($name($workspace->text())?->value ?? ''));

        return [
            $this->command(
                'text.undo', 'Undo', null, fn (TextEditor $editor) => $editor->undo(),
                fn (TextComparison $text) => $text->hasKeyboard && $text->editing->canUndo(),
                'Primary+Z', replaces: 'standard.undo',
                caption: $step('Undo', fn (TextComparison $text): ?StepName => $text->editing?->undoName()),
            ),
            $this->command(
                'text.redo', 'Redo', null, fn (TextEditor $editor) => $editor->redo(),
                fn (TextComparison $text) => $text->hasKeyboard && $text->editing->canRedo(),
                'Primary+Shift+Z', replaces: 'standard.redo',
                caption: $step('Redo', fn (TextComparison $text): ?StepName => $text->editing?->redoName()),
            ),
            $this->command('text.cut', 'Cut', null, fn (TextEditor $editor) => $editor->cut(), $hasSelection, 'Primary+X', replaces: 'standard.cut'),
            $this->command('text.copy', 'Copy', null, fn (TextEditor $editor) => $editor->copy(), $hasSelection, 'Primary+C', replaces: 'standard.copy'),
            $this->command('text.paste', 'Paste', null, fn (TextEditor $editor) => $editor->paste(), fn (TextComparison $text) => $text->hasKeyboard, 'Primary+V', replaces: 'standard.paste'),
        ];
    }

    /**
     * @return list<Command>
     */
    private function deleting(): array
    {
        $delete = fn (string $id, string $title, Closure $act, ?string $shortcut = null) => $this->command(
            $id, $title, Group::EDIT, $act, fn (TextComparison $text) => $text->hasKeyboard && $text->display->fullEdit, $shortcut,
        );

        return [
            $this->command('text.delete', 'Delete', Group::EDIT, fn (TextEditor $editor) => $editor->delete(), fn (TextComparison $text) => ! $text->selection->isEmpty()),
            $this->command('text.delete-line', 'Delete Line', Group::EDIT, fn (TextEditor $editor) => $editor->deleteLine()),
            $delete('text.delete-to-line-start', 'Delete to Start of Line', fn (TextEditor $editor) => $editor->deleteToLineStart(), 'Primary+Backspace'),
            $delete('text.delete-to-line-end', 'Delete to End of Line', fn (TextEditor $editor) => $editor->deleteToLineEnd(), 'Ctrl+K'),
            $delete('text.delete-word', 'Delete Word', fn (TextEditor $editor) => $editor->deleteWord()),
            $delete('text.delete-to-word-start', 'Delete to Start of Word', fn (TextEditor $editor) => $editor->deleteToWordStart(), 'Alt+Backspace'),
            $delete('text.delete-to-word-end', 'Delete to End of Word', fn (TextEditor $editor) => $editor->deleteToWordEnd(), 'Alt+Delete'),
        ];
    }

    /**
     * @return list<Command>
     */
    private function wholeLines(): array
    {
        return [
            $this->command('text.insert-line-before', 'Insert Line Before', Group::EDIT, fn (TextEditor $editor) => $editor->insertLineBefore(), shortcut: 'Ctrl+Shift+Enter', beginsSection: true),
            $this->command('text.insert-line-after', 'Insert Line After', Group::EDIT, fn (TextEditor $editor) => $editor->insertLineAfter(), shortcut: 'Ctrl+Enter'),
            $this->command('text.indent', 'Increase Indent', Group::EDIT, fn (TextEditor $editor) => $editor->indent(), shortcut: 'Primary+]'),
            $this->command('text.unindent', 'Decrease Indent', Group::EDIT, fn (TextEditor $editor) => $editor->unindent(), shortcut: 'Primary+['),
        ];
    }

    /**
     * @return list<Command>
     */
    private function copyingAcross(): array
    {
        $canCopy = fn (Side $from) => fn (TextComparison $text, TextEditor $editor) => ! $text->editing->isReadOnly($from->other()) && $editor->rowsToCopy() !== [];
        $canCopyLine = fn (Side $from) => fn (TextComparison $text) => ! $text->editing->isReadOnly($from->other()) && $text->differences->isDifference($text->selection->row);
        $fromCaret = fn (Closure $act) => fn (TextComparison $text, TextEditor $editor) => $act($text->selection->side)($text, $editor);
        $other = fn (string $title) => fn (Workspace $workspace) => $title.($workspace->text()->selection?->side === Side::RIGHT ? ' (Left)' : ' (Right)');

        return [
            $this->command('text.copy-to-right', 'Copy to Right', Group::EDIT, fn (TextEditor $editor) => $editor->copyAcross(Side::LEFT), $canCopy(Side::LEFT), 'Primary+Alt+Right', beginsSection: true),
            $this->command('text.copy-to-left', 'Copy to Left', Group::EDIT, fn (TextEditor $editor) => $editor->copyAcross(Side::RIGHT), $canCopy(Side::RIGHT), 'Primary+Alt+Left'),
            $this->command(
                'text.copy-to-other', 'Copy to Other Side', Group::EDIT,
                fn (TextEditor $editor, TextComparison $text) => $editor->copyAcross($text->selection->side),
                $fromCaret($canCopy), caption: $other('Copy to Other Side'),
            ),
            $this->command('text.copy-line-to-right', 'Copy Line to Right', Group::EDIT, fn (TextEditor $editor) => $editor->copyLineAcross(Side::LEFT), $canCopyLine(Side::LEFT), 'Primary+Ctrl+Right'),
            $this->command('text.copy-line-to-left', 'Copy Line to Left', Group::EDIT, fn (TextEditor $editor) => $editor->copyLineAcross(Side::RIGHT), $canCopyLine(Side::RIGHT), 'Primary+Ctrl+Left'),
            $this->command(
                'text.copy-line-to-other', 'Copy Line to Other Side', Group::EDIT,
                fn (TextEditor $editor, TextComparison $text) => $editor->copyLineAcross($text->selection->side),
                $fromCaret($canCopyLine), caption: $other('Copy Line to Other Side'),
            ),
        ];
    }

    /**
     * @param  Closure(TextEditor, TextComparison): mixed  $act
     * @param  (Closure(TextComparison, TextEditor): bool)|null  $enabled  Null when having read the files is enough.
     * @param  (Closure(Workspace): string)|null  $caption
     */
    private function command(
        string $id,
        string $title,
        ?Group $group,
        Closure $act,
        ?Closure $enabled = null,
        ?string $shortcut = null,
        bool $beginsSection = false,
        ?string $replaces = null,
        ?Closure $caption = null,
    ): Command {
        return new Command(
            id: $id,
            title: $title,
            group: $group,
            run: function (Workspace $workspace) use ($act): void {
                $tab = $workspace->active;
                $act($this->editor($workspace, $tab), $tab->content);
                $workspace->touch($tab);
            },
            shortcut: $shortcut,
            tab: TabKind::TEXT,
            enabled: fn (Workspace $workspace) => ! is_null($workspace->text()->editing)
                && (is_null($enabled) || $enabled($workspace->text(), $this->editor($workspace, $workspace->active))),
            beginsSection: $beginsSection,
            replaces: $replaces,
            caption: $caption,
        );
    }

    private function editor(Workspace $workspace, Tab $tab): TextEditor
    {
        return new TextEditor($workspace, $tab, $this->clipboard, $this->questions);
    }
}
