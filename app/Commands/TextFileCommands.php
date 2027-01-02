<?php

namespace App\Commands;

use App\Workspace\Question;
use App\Workspace\Questions;
use App\Workspace\Tab;
use App\Workspace\TabKind;
use App\Workspace\TextComparison;
use App\Workspace\TextSaver;
use App\Workspace\TextWork;
use App\Workspace\UnsavedText;
use App\Workspace\Workspace;
use Closure;

/**
 * The commands between the texts of a comparison and their files: saving a side, reading both again, and
 * comparing the texts anew.
 */
class TextFileCommands
{
    public function __construct(
        private readonly TextSaver $saver,
        private readonly UnsavedText $unsaved,
        private readonly Questions $questions,
    ) {}

    /**
     * @return list<Command>
     */
    public function all(): array
    {
        return [
            $this->command(
                'text.save', 'Save File', Group::FILE, 'Primary+S',
                fn (Workspace $workspace, Tab $tab) => $this->saver->save($tab, $tab->content->selection->side),
                fn (TextComparison $text) => $text->editing?->isModified($text->selection->side) ?? false,
            ),
            $this->command(
                'text.save-as', 'Save File As…', Group::FILE, 'Primary+Shift+S',
                fn (Workspace $workspace, Tab $tab) => $this->saver->saveAs($tab, $tab->content->selection->side),
                fn (TextComparison $text) => ! is_null($text->editing) && ! $text->editing->comparison->document($text->selection->side)->isReadOnly(),
                beginsSection: false,
            ),
            $this->command(
                'text.reload', 'Reload Files', Group::ACTIONS, 'Primary+R',
                fn (Workspace $workspace, Tab $tab) => $this->unsaved->settle([$tab], fn () => $this->ask($workspace, $tab, TextWork::READ)),
                fn (TextComparison $text) => ! $text->isBusy() && ($text->session->left !== '' || $text->session->right !== ''),
            ),
            $this->command(
                'text.recompare', 'Recompare Files', Group::ACTIONS, 'Primary+Shift+R',
                $this->recompare(...),
                fn (TextComparison $text) => ! is_null($text->editing) && ! $text->isBusy(),
                beginsSection: false,
            ),
            $this->command(
                'text.swap', 'Swap Sides', Group::ACTIONS, null,
                fn (Workspace $workspace, Tab $tab) => $this->unsaved->settle([$tab], fn () => $workspace->swapTexts($tab)),
                fn (TextComparison $text) => ! $text->isBusy() && $text->session->left !== $text->session->right,
            ),
        ];
    }

    /**
     * Edits stay, and what can be undone does not, so the user is asked when there is something.
     */
    private function recompare(Workspace $workspace, Tab $tab): void
    {
        $goOn = fn () => $this->ask($workspace, $tab, TextWork::RECOMPARE);

        if (! $tab->content->editing->canUndo() && ! $tab->content->editing->canRedo()) {
            $goOn();

            return;
        }

        $question = new Question('Recompare the files?', 'What was changed stays, but it can no longer be undone.', ['Recompare', 'Cancel']);
        $this->questions->ask($question, fn (int $answer) => $answer === 0 ? $goOn() : null);
    }

    private function ask(Workspace $workspace, Tab $tab, TextWork $work): void
    {
        $tab->content->notify(null);
        $tab->content->ask($work);
        $workspace->touch($tab);
    }

    /**
     * @param  Closure(Workspace, Tab): mixed  $run
     * @param  Closure(TextComparison): bool  $enabled
     */
    private function command(string $id, string $title, Group $group, ?string $shortcut, Closure $run, Closure $enabled, bool $beginsSection = true): Command
    {
        return new Command(
            id: $id,
            title: $title,
            group: $group,
            run: $run,
            shortcut: $shortcut,
            tab: TabKind::TEXT,
            enabled: fn (Workspace $workspace) => $enabled($workspace->text()),
            beginsSection: $beginsSection,
        );
    }
}
