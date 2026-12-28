<?php

namespace App\Workspace;

use App\Text\Encoding;
use App\Text\Side;

/**
 * Has a side of a text comparison read again in an encoding the user chose, or in the one its bytes show.
 * That is also the way out for a file that can only be read because its bytes are not what they were taken
 * for. The choice holds for as long as the files are open.
 */
class EncodingChoice
{
    public function __construct(
        private readonly Workspace $workspace,
        private readonly Questions $questions,
    ) {}

    /**
     * Whether there is a file on a side to be read in another encoding, and nothing is being done to the texts.
     */
    public function isOffered(TextComparison $text, Side $side): bool
    {
        return ! is_null($text->editing) && ! is_null($text->editing->file($side)->stamp) && ! $text->isBusy();
    }

    /**
     * The encoding that was chosen for a side, or null when it has the one its bytes show.
     */
    public function chosen(TextComparison $text, Side $side): ?Encoding
    {
        return $text->editing?->file($side)->chosen;
    }

    /**
     * Read a side again in an encoding, or with null in the one its bytes show. The user is asked first when
     * the side has text that is not saved, for that is lost.
     */
    public function choose(Tab $tab, Side $side, ?Encoding $encoding): void
    {
        $text = $tab->content;

        if (! $text instanceof TextComparison || ! $this->isOffered($text, $side) || $this->questions->isAsking() || $this->chosen($text, $side) === $encoding) {
            return;
        }

        if (! $text->editing->isModified($side)) {
            $this->read($tab, $text, $side, $encoding);

            return;
        }

        $name = basename($text->path($side));
        $question = new Question(
            is_null($encoding) ? "Read “{$name}” again in the encoding found in it?" : "Read “{$name}” again as {$encoding->title()}?",
            'Reading it again loses what was changed here and not saved.',
            ['Keep Mine', 'Read Again'],
            loses: 'Read Again',
        );

        $this->questions->ask($question, function (int $answer) use ($tab, $text, $side, $encoding): void {
            if ($answer === 1 && $tab->content === $text) {
                $text->whenFree(fn () => $this->read($tab, $text, $side, $encoding));
            }
        });
    }

    private function read(Tab $tab, TextComparison $text, Side $side, ?Encoding $encoding): void
    {
        $text->notify(null);
        $text->askToReadAs($side, $encoding);
        $this->workspace->touch($tab);
    }
}
