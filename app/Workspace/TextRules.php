<?php

namespace App\Workspace;

use App\Sessions\AppSettings;
use App\Text\Settings;
use App\Workspace\Forms\RulesForm;

/**
 * Has the user say how two texts are compared, and has them compared that way.
 */
class TextRules
{
    public function __construct(
        private readonly Workspace $workspace,
        private readonly TextQuestion $question,
        private readonly Questions $questions,
        private readonly AppSettings $settings,
    ) {}

    public function ask(Tab $tab): void
    {
        $text = $tab->content;

        if ($this->question->isAsking() || $this->questions->isAsking()) {
            return;
        }

        $form = new RulesForm($text->session->settings->comparison, $text->editing?->canUndo() || $text->editing?->canRedo());

        $this->question->ask(TextDialog::RULES, $form, function (bool $agreed) use ($tab, $text, $form): void {
            if (! $agreed) {
                return;
            }

            if ($form->isForNew) {
                $this->settings->rememberTextRules($form->rules());
            }

            if ($tab->content === $text) {
                $this->compare($tab, $text, $form->rules());
            }
        });
    }

    /**
     * Compare the texts as they are now by other rules. Files that could not be read are read again, since the
     * rules may have been why.
     */
    private function compare(Tab $tab, TextComparison $text, Settings $rules): void
    {
        $settings = $text->session->settings;

        // Two objects with the same rules are the same rules.
        if ($rules == $settings->comparison) {
            return;
        }

        $text->notify(null);
        $this->workspace->changeSession($tab, $text->session->with($settings->with(comparison: $rules)));

        if ($text->session->hasSide()) {
            $text->ask(is_null($text->editing) ? TextWork::READ : TextWork::RECOMPARE);
            $this->workspace->touch($tab);
        }
    }
}
