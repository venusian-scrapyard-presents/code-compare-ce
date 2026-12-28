<?php

namespace App\Workspace;

use App\Sessions\AppSettings;
use App\Text\Encoding;
use App\Text\ReadOnlyDocument;
use App\Text\Saving\Backups;
use App\Text\Saving\SaveFailed;
use App\Text\Saving\SaveOutcome;
use App\Text\Side;
use App\Text\UnwritableCharacter;
use App\Text\UnwritableText;
use Closure;

/**
 * Saves a side of a text comparison, with every question that can come up on the way. The text stays as
 * it is, unsaved, whenever the user says no or something goes wrong.
 *
 * Where the user has asked for it, the file a save replaces is kept as a backup first.
 */
class TextSaver
{
    /**
     * @param  AppSettings|null  $settings  Says whether backups are kept, each time a side is saved.
     * @param  Backups|null  $backups  Where they are kept. Without both, none are.
     */
    public function __construct(
        private readonly Workspace $workspace,
        private readonly Questions $questions,
        private readonly SavedRows $rows,
        private readonly ?AppSettings $settings = null,
        private readonly ?Backups $backups = null,
    ) {}

    /**
     * Save a side to its file. Where nothing can be written, it asks for another place.
     *
     * @param  (Closure(bool): void)|null  $then  Told whether the file holds the text now.
     */
    public function save(Tab $tab, Side $side, ?Closure $then = null): void
    {
        $tab->content->whenFree(fn () => $this->write($tab, $side, null, $then ?? fn () => null));
    }

    /**
     * Ask for a name and save a side there. It is the side's file from then on.
     *
     * @param  (Closure(bool): void)|null  $then
     */
    public function saveAs(Tab $tab, Side $side, ?Closure $then = null): void
    {
        $tab->content->whenFree(fn () => $this->askWhere($tab, $side, $then ?? fn () => null));
    }

    /**
     * @param  string|null  $path  Another path than the side's own, or null for that.
     * @param  Closure(bool): void  $then
     * @param  list<SaveOutcome>  $confirmed  The questions that were answered with yes.
     */
    private function write(Tab $tab, Side $side, ?string $path, Closure $then, array $confirmed = [], ?Encoding $encoding = null): void
    {
        $text = $tab->content;

        if (is_null($path) && $text->path($side) === '') {
            $this->askWhere($tab, $side, $then);

            return;
        }

        $save = fn (): SaveOutcome => is_null($path)
            ? $text->editing->save($side, $confirmed, $encoding)
            : $text->editing->saveAs($side, $path, $confirmed, $encoding);
        $backups = $this->settings?->keepsBackups() ? $this->backups : null;

        try {
            $outcome = is_null($backups) ? $save() : $backups->saving($path ?? $text->path($side), time(), $save);
        } catch (SaveFailed $failure) {
            $this->tell($tab, $failure->getMessage());
            $this->askWhere($tab, $side, $then);

            return;
        } catch (UnwritableText $refusal) {
            $this->askForEncoding($tab, $side, $path, $then, $confirmed, $refusal);

            return;
        } catch (ReadOnlyDocument $refusal) {
            $this->tell($tab, $refusal->getMessage());
            $then(false);

            return;
        }

        $name = basename($path ?? $text->path($side));
        $again = fn () => $this->write($tab, $side, $path, $then, [...$confirmed, $outcome], $encoding);

        match ($outcome) {
            SaveOutcome::SAVED => $this->saved($tab, $side, $path, $then),
            SaveOutcome::NOT_MODIFIED => $then(true),
            SaveOutcome::CHANGED_ON_DISK => $this->confirm(
                $tab,
                new Question("Replace “{$name}”?", 'Another program has changed the file since it was opened here. Saving replaces what it holds now.', ['Replace', 'Cancel'], loses: 'Replace'),
                $again,
                $then,
            ),
            SaveOutcome::WRITE_PROTECTED => $this->confirm(
                $tab,
                new Question("Save “{$name}” although it is write-protected?", 'The file is marked as one not to write to.', ['Save', 'Cancel']),
                $again,
                $then,
            ),
        };
    }

    /**
     * @param  Closure(bool): void  $then
     */
    private function saved(Tab $tab, Side $side, ?string $path, Closure $then): void
    {
        if (! is_null($path) && $path !== $tab->content->path($side)) {
            $this->workspace->savedAs($tab, $side, $path);
        }

        $this->rows->saved($tab);
        $this->tell($tab, null);
        $then(true);
    }

    /**
     * @param  Closure(): void  $goOn
     * @param  Closure(bool): void  $then
     */
    private function confirm(Tab $tab, Question $question, Closure $goOn, Closure $then): void
    {
        $this->workspace->activate($tab);
        $this->questions->ask($question, fn (int $answer) => $answer === 0 ? $goOn() : $then(false));
    }

    /**
     * @param  Closure(bool): void  $then
     */
    private function askWhere(Tab $tab, Side $side, Closure $then): void
    {
        // A file that is on one side only has no name on the other, and gets the same one to begin with.
        $path = $tab->content->path($side) ?: $tab->content->path($side->other());
        $folder = dirname($path);

        $this->workspace->activate($tab);
        $this->questions->askPath(
            basename($path),
            $path !== '' && is_dir($folder) ? $folder : null,
            fn (?string $chosen) => is_null($chosen) ? $then(false) : $this->write($tab, $side, $chosen, $then),
        );
    }

    /**
     * The encoding cannot hold all of the text. Two that can are offered; none in which some would be lost.
     *
     * @param  Closure(bool): void  $then
     * @param  list<SaveOutcome>  $confirmed
     */
    private function askForEncoding(Tab $tab, Side $side, ?string $path, Closure $then, array $confirmed, UnwritableText $refusal): void
    {
        $encodings = [Encoding::UTF_8, Encoding::UTF_16LE];
        $characters = implode(' ', array_map(fn (UnwritableCharacter $one) => $one->character, array_slice($refusal->characters, 0, 10)));
        $more = count($refusal->characters) > 10 ? ' …' : '';
        $line = $refusal->characters[0]->line + 1;
        $name = basename($path ?? $tab->content->path($side));

        $question = new Question(
            "Save “{$name}” in another encoding?",
            "{$refusal->encoding->title()} cannot hold these characters, which would be lost: {$characters}{$more}\nThe first is on line {$line}.",
            ['Save as UTF-8', 'Save as UTF-16', 'Cancel'],
        );

        $this->workspace->activate($tab);
        $this->questions->ask($question, fn (int $answer) => isset($encodings[$answer])
            ? $this->write($tab, $side, $path, $then, $confirmed, $encodings[$answer])
            : $then(false));
    }

    private function tell(Tab $tab, ?string $notice): void
    {
        $tab->content->notify($notice);
        $this->workspace->touch($tab);
    }
}
