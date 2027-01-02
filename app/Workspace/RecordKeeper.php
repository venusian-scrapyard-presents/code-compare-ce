<?php

namespace App\Workspace;

use App\Text\Recovery\LostComparison;
use App\Text\Recovery\Record;
use App\Text\Recovery\RecordNotWritten;
use App\Text\Recovery\RecordStore;
use App\Text\Side;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Writes the unsaved text of open comparisons down, so that it is not lost when the app ends without having
 * asked about it.
 *
 * There is a record of a side for as long as it has text to save. It is written some time after an edit,
 * and again at that interval while the text goes on changing. The files being compared are never touched.
 */
class RecordKeeper
{
    /** @var array<int, KeptText> The open text comparisons, by the tab's id. */
    private array $kept = [];

    private int $lastNumber = 0;

    private bool $hasStopped = false;

    /**
     * @param  float  $every  The shortest time between two writes for one comparison, in seconds.
     * @param  int  $longest  The longest text that is written down, in bytes.
     */
    public function __construct(
        private readonly Workspace $workspace,
        private readonly LoopInterface $loop,
        private readonly RecordStore $store,
        private readonly float $every,
        private readonly int $longest = 256 << 20,
    ) {
        $workspace->onChange($this->heard(...));
        $loop->onStop($this->stop(...));
    }

    /**
     * Take the records of a comparison over that was opened with recovered text.
     */
    public function adopt(Tab $tab, LostComparison $lost): void
    {
        $kept = $this->kept[$tab->id] ??= new KeptText($tab->content, ++$this->lastNumber);

        foreach ($lost->files as $name => $file) {
            $side = $lost->records[$name]->side;
            $kept->files[$name] = $this->store->adopt($file, $kept->number, $side);
            $kept->known[$name] = $this->mark($kept->text, $side);
        }

        $this->look($tab, $kept);
    }

    /**
     * The user wants the unsaved text of a side to be lost. Should the side go on after all, it is written
     * down again with the next edit.
     */
    public function discarded(Tab $tab, Side $side): void
    {
        if (isset($this->kept[$tab->id])) {
            $kept = $this->kept[$tab->id];
            $this->forget($kept, $side);
            $kept->known[$side->name] = $this->mark($kept->text, $side);
        }
    }

    /**
     * The app ends. What has not been saved nor discarded by now was not asked about, as when the system
     * ends the app, so it is written down without waiting.
     */
    public function stop(): void
    {
        if ($this->hasStopped) {
            return;
        }

        $this->hasStopped = true;

        foreach ($this->kept as $kept) {
            $kept->next?->cancel();

            try {
                $this->write($kept);
            } catch (RecordNotWritten) {
                // The records written before are still there, and nobody can be told any more.
                continue;
            }
        }

        $this->store->close();
    }

    private function heard(Change $change, Tab $tab): void
    {
        if ($this->hasStopped) {
            return;
        }

        $kept = $this->kept[$tab->id] ?? null;

        if (! is_null($kept) && ($change === Change::CLOSED || $tab->content !== $kept->text)) {
            $kept->next?->cancel();
            array_map(fn (Side $side) => $this->forget($kept, $side), Side::cases());
            unset($this->kept[$tab->id]);
            $kept = null;
        }

        if ($change !== Change::CLOSED && $tab->isChanged()) {
            $kept = $this->kept[$tab->id] ??= new KeptText($tab->content, ++$this->lastNumber);
        }

        if (! is_null($kept)) {
            $this->look($tab, $kept);
        }
    }

    /**
     * Drop the records of sides that are saved, and see to it that the others are written in time.
     */
    private function look(Tab $tab, KeptText $kept): void
    {
        foreach (Side::cases() as $side) {
            if (! $kept->text->editing->isModified($side)) {
                $this->forget($kept, $side);
            }
        }

        if (is_null($kept->next) && $tab->isChanged()) {
            $passed = is_null($kept->writtenAt) ? 0.0 : (hrtime(true) - $kept->writtenAt) / 1e9;
            $kept->next = $this->loop->at(max(0.0, $this->every - $passed), fn () => $this->turn($tab, $kept));
        }
    }

    /**
     * The time has come to write what has changed. While something is unsaved it comes again.
     */
    private function turn(Tab $tab, KeptText $kept): void
    {
        $kept->next = null;

        if ($this->hasStopped || ($this->kept[$tab->id] ?? null) !== $kept) {
            return;
        }

        $problem = null;

        try {
            $this->write($kept);
            $kept->hasFailed = false;
        } catch (RecordNotWritten $failure) {
            $problem = $kept->hasFailed ? null : $failure->getMessage();
            $kept->hasFailed = true;
            $kept->writtenAt = hrtime(true);
        }

        $this->look($tab, $kept);

        if (! is_null($problem)) {
            $kept->text->notify("The unsaved text cannot be kept for the case that the app ends. {$problem}");
            $this->workspace->touch($tab);
        }
    }

    /**
     * @throws RecordNotWritten
     */
    private function write(KeptText $kept): void
    {
        $editing = $kept->text->editing;

        foreach ($editing->unsavedSides() as $side) {
            $mark = $this->mark($kept->text, $side);

            // A file with damaged bytes is never written, so there is no text of it that a save would lose.
            if (($kept->known[$side->name] ?? null) == $mark || $editing->comparison->document($side)->isReadOnly()) {
                continue;
            }

            // A record is written and read as a whole, which a text of this length would hold the app up for.
            if ($editing->comparison->document($side)->lengthRead() > $this->longest) {
                throw RecordNotWritten::tooLong();
            }

            $old = $kept->files[$side->name] ?? null;
            $kept->files[$side->name] = $this->store->write($kept->number, Record::of($editing, $side, time()));
            $kept->known[$side->name] = $mark;
            $kept->writtenAt = hrtime(true);

            if (! is_null($old) && $old !== $kept->files[$side->name]) {
                $this->store->remove($old);
            }
        }
    }

    private function forget(KeptText $kept, Side $side): void
    {
        if (isset($kept->files[$side->name])) {
            $this->store->remove($kept->files[$side->name]);
        }

        unset($kept->files[$side->name], $kept->known[$side->name]);
    }

    /**
     * What a record of a side depends on. When it is the same as before there is nothing new to write.
     */
    private function mark(TextComparison $text, Side $side): array
    {
        $editing = $text->editing;

        return [$editing->revision($side), $editing->file($side), $editing->path($side->other()), $editing->comparison->document($side)->encoding];
    }
}
