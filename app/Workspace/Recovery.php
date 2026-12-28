<?php

namespace App\Workspace;

use App\Text\Recovery\LostComparison;
use App\Text\Recovery\RecordNotWritten;
use App\Text\Recovery\RecordStore;
use App\Text\Side;

/**
 * Offers the unsaved text that earlier runs of the app left behind. The user opens it or discards it, and
 * what they do neither with is offered by the next run again.
 *
 * Nothing here writes to the files that were compared: opened text is unsaved text, and saving it is the
 * user's to do.
 */
class Recovery
{
    /** @var list<LostComparison> What was found and is neither opened nor discarded. */
    private array $lost = [];

    /** @var list<string> */
    private array $notices = [];

    public function __construct(
        private readonly Workspace $workspace,
        private readonly Questions $questions,
        private readonly RecordStore $store,
        private readonly RecordKeeper $keeper,
    ) {
        $workspace->onChange($this->heard(...));
    }

    /**
     * Look for what was left behind. It is done once, as the app starts.
     */
    public function start(): void
    {
        try {
            $found = $this->store->abandoned();
        } catch (RecordNotWritten $failure) {
            $this->notices = ["Unsaved text may have been kept, but could not be looked for. {$failure->getMessage()}"];

            return;
        }

        $this->lost = $found->comparisons;
        $this->notices = array_map(fn (string $file) => "Unsaved text was kept that cannot be read. It is left in {$file}.", $found->damaged);
    }

    /**
     * What there is to open or to discard, the oldest first. What is being opened in a tab is not among it.
     *
     * @return list<LostComparison>
     */
    public function offers(): array
    {
        $opening = array_map(fn (Tab $tab) => $tab->content instanceof TextComparison ? $tab->content->lost : null, $this->workspace->tabs);

        return array_values(array_filter($this->lost, fn (LostComparison $lost) => ! in_array($lost, $opening, true)));
    }

    /**
     * What went wrong with records, as sentences to show.
     *
     * @return list<string>
     */
    public function notices(): array
    {
        return $this->notices;
    }

    /**
     * Open a comparison with its recovered text. Where the same files are open already with other unsaved
     * text, the user is taken there instead, for one of the two would write over the other.
     */
    public function open(LostComparison $lost): void
    {
        $open = $this->workspace->tabWith($lost->path(Side::LEFT), $lost->path(Side::RIGHT));

        if ($open?->isChanged()) {
            $open->content->notify('These files have other unsaved text here. Save or close them, and then open the recovered text.');
            $this->workspace->activate($open);
            $this->workspace->touch($open);

            return;
        }

        $this->workspace->recover($lost);
    }

    /**
     * Ask whether the text may be lost, and if so delete its records.
     */
    public function discard(LostComparison $lost): void
    {
        if ($this->questions->isAsking()) {
            return;
        }

        $names = implode(' and ', array_unique(array_map(fn (Side $side) => '“'.$this->nameOf($lost, $side).'”', $this->sidesOf($lost))));
        $question = new Question(
            "Discard the recovered text of {$names}?",
            'It was never saved, and is nowhere else. The files themselves are not changed.',
            ['Cancel', 'Discard'],
            loses: 'Discard',
        );

        $this->questions->ask($question, function (int $answer) use ($lost): void {
            if ($answer === 1) {
                array_map($this->store->remove(...), $lost->files);
                $this->drop($lost);
                $this->workspace->touch($this->workspace->active);
            }
        });
    }

    /**
     * The name of a file with recovered text, or of the one opposite while it has none itself.
     */
    public function nameOf(LostComparison $lost, Side $side): string
    {
        return basename($lost->path($side) ?: $lost->path($side->other()));
    }

    /**
     * The sides whose text was recovered.
     *
     * @return list<Side>
     */
    public function sidesOf(LostComparison $lost): array
    {
        return array_values(array_filter(Side::cases(), fn (Side $side) => ! is_null($lost->record($side))));
    }

    /**
     * Once the text is in its tab, its record is that of the tab.
     */
    private function heard(Change $change, Tab $tab): void
    {
        $text = $tab->content;

        if ($change !== Change::CLOSED && $text instanceof TextComparison && ! is_null($lost = $text->lost) && ! is_null($text->editing)) {
            $text->recovered();
            $this->drop($lost);
            $this->keeper->adopt($tab, $lost);
        }
    }

    private function drop(LostComparison $lost): void
    {
        $this->lost = array_values(array_filter($this->lost, fn (LostComparison $one) => $one !== $lost));
    }
}
