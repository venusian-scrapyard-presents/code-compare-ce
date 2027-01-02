<?php

namespace App\Commands;

use App\Text\Side;
use App\Workspace\Forms\GoToForm;
use App\Workspace\Questions;
use App\Workspace\Tab;
use App\Workspace\TabKind;
use App\Workspace\TextBrowser;
use App\Workspace\TextComparison;
use App\Workspace\TextDialog;
use App\Workspace\TextFinder;
use App\Workspace\TextQuestion;
use App\Workspace\TextRules;
use App\Workspace\TextStatus;
use App\Workspace\Workspace;
use Closure;

/**
 * The commands on a text comparison that ask something first: what to search for, which line to go to, and how the
 * texts are compared.
 */
class TextSearchCommands
{
    public function __construct(
        private readonly TextFinder $finder,
        private readonly TextRules $rules,
        private readonly TextQuestion $question,
        private readonly Questions $questions,
    ) {}

    /**
     * @return list<Command>
     */
    public function all(): array
    {
        $hasQuery = fn () => $this->finder->query->text !== '';
        $hasSelection = fn (TextComparison $text, Tab $tab) => $this->finder->hasSelection($tab);
        $canReplace = fn (TextComparison $text) => $hasQuery() && $text->display->fullEdit;

        return [
            $this->command('text.find', 'Find…', 'Primary+F', fn (Tab $tab) => $this->finder->ask($tab)),
            $this->command('text.find-next', 'Find Next', 'Primary+G', fn (Tab $tab) => $this->finder->find($tab, 1), $hasQuery),
            $this->command('text.find-previous', 'Find Previous', 'Primary+Shift+G', fn (Tab $tab) => $this->finder->find($tab, -1), $hasQuery),
            $this->command('text.find-selection', 'Use Selection for Find', 'Primary+E', fn (Tab $tab) => $this->finder->useSelection($tab), $hasSelection),
            $this->command('text.replace', 'Replace…', 'Primary+Alt+F', fn (Tab $tab) => $this->finder->ask($tab, isReplacing: true), beginsSection: true),
            $this->command('text.replace-next', 'Replace and Find Next', 'Primary+Alt+G', fn (Tab $tab) => $this->finder->replace($tab), $canReplace),
            $this->command('text.go-to-line', 'Go to Line…', 'Primary+L', fn (Tab $tab, Workspace $workspace) => $this->askLine($workspace, $tab), beginsSection: true),
            new Command(
                id: 'text.rules',
                title: 'Rules…',
                group: Group::VIEW,
                run: fn (Workspace $workspace, Tab $tab) => $this->rules->ask($tab),
                tab: TabKind::TEXT,
                enabled: fn (Workspace $workspace) => ! $workspace->text()->isBusy(),
                beginsSection: true,
            ),
        ];
    }

    /**
     * Ask for a line of the side the caret is on, beginning with its place.
     */
    private function askLine(Workspace $workspace, Tab $tab): void
    {
        if ($this->question->isAsking() || $this->questions->isAsking()) {
            return;
        }

        $text = $tab->content;
        $lines = array_map(fn (Side $side) => count($text->editing->comparison->document($side)), array_column(Side::cases(), null, 'name'));
        $line = $text->editing->comparison->row($text->selection->row)->line($text->selection->side);
        $form = new GoToForm($lines, $text->selection->side, is_null($line) ? '' : ($line + 1).':'.TextStatus::column($text));

        $this->question->ask(TextDialog::GO_TO, $form, function (bool $agreed) use ($workspace, $tab, $text, $form): void {
            if (! $agreed || $tab->content !== $text) {
                return;
            }

            $text->whenFree(function () use ($workspace, $tab, $text, $form): void {
                // Another program may have made the file shorter meanwhile.
                [$line, $column] = $form->place();
                $line = min($line, count($text->editing->comparison->document($form->side)));
                new TextBrowser($workspace, $tab)->goToLine($form->side, $line, $column);
                $workspace->touch($tab);
            });
        });
    }

    /**
     * @param  Closure(Tab, Workspace): mixed  $run
     * @param  (Closure(TextComparison, Tab): bool)|null  $enabled  Null when having read the files is enough.
     */
    private function command(string $id, string $title, string $shortcut, Closure $run, ?Closure $enabled = null, bool $beginsSection = false): Command
    {
        return new Command(
            id: $id,
            title: $title,
            group: Group::SEARCH,
            run: fn (Workspace $workspace, Tab $tab) => $run($tab, $workspace),
            shortcut: $shortcut,
            tab: TabKind::TEXT,
            enabled: fn (Workspace $workspace, Tab $tab) => ! is_null($workspace->text()->editing)
                && (is_null($enabled) || $enabled($workspace->text(), $tab)),
            beginsSection: $beginsSection,
        );
    }
}
