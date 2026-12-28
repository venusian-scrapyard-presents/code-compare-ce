<?php

namespace App\Workspace;

use App\Text\Editing\EditableComparison;
use App\Text\Editing\FinishedReload;
use App\Text\Editing\FoundAlignment;
use App\Text\Editing\PendingAlignment;
use App\Text\Editing\PendingReload;
use App\Text\Recovery\LostComparison;
use App\Text\Recovery\RecoveredPair;
use App\Text\Recovery\RecoverySource;
use App\Text\Saving\OpenedPair;
use App\Text\Saving\PairSource;
use App\Text\Saving\TextFile;
use App\Text\Side;
use Closure;
use Throwable;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\WorkerPools\ShouldPool;
use Voyager\Contracts\IOPools\WorkerPools\WorkerPool;

/**
 * Has workers read and align the texts of open tabs, while the loop turns.
 *
 * It answers a tab from when a view first shows it until the tab closes. A command that wants the files
 * read or the texts aligned again asks the comparison for it, and tells the workspace.
 */
class TextReader
{
    /** @var array<int, Tab> The tabs it answers, by id. */
    private array $followed = [];

    private bool $hasStopped = false;

    /**
     * @param  Closure(PairSource): ShouldPool  $reading  Makes the gig that reads a pair, which answers with an OpenedPair.
     * @param  Closure(PendingAlignment): ShouldPool  $aligning  Makes the gig that aligns lines, which answers with a FoundAlignment.
     * @param  Closure(PendingReload): ShouldPool  $reloading  Makes the gig that reads one side again, which answers with a FinishedReload or with why it could not.
     * @param  Closure(RecoverySource): ShouldPool  $recovering  Makes the gig that reads a pair with recovered text, which answers with a RecoveredPair.
     */
    public function __construct(
        private readonly Workspace $workspace,
        private readonly WorkerPool $pool,
        private readonly LoopInterface $loop,
        private readonly Closure $reading,
        private readonly Closure $aligning,
        private readonly Closure $reloading,
        private readonly Closure $recovering,
    ) {
        $workspace->onChange($this->heard(...));

        // Nothing is heard from a worker once the loop has stopped, and none may be started then.
        $loop->onStop(function (): void {
            $this->hasStopped = true;
        });
    }

    /**
     * Do what a tab asks for from now on, which begins with reading its files.
     */
    public function follow(Tab $tab): void
    {
        if (! isset($this->followed[$tab->id])) {
            $this->followed[$tab->id] = $tab;
            $this->answer($tab);
        }
    }

    private function heard(Change $change, Tab $tab): void
    {
        if ($change === Change::CLOSED) {
            unset($this->followed[$tab->id]);
        } elseif (isset($this->followed[$tab->id])) {
            $this->answer($tab);
        }
    }

    private function answer(Tab $tab): void
    {
        $text = $tab->content;

        if ($this->hasStopped || ! $text instanceof TextComparison || is_null($text->wanted) || ! is_null($text->doing)) {
            return;
        }

        match ($text->begin()) {
            TextWork::READ => $this->read($tab, $text),
            TextWork::RECOMPARE => $this->align($tab, $text, $text->editing->recomparison($text->session->settings->comparison)),
            TextWork::ALIGN_PASTE => $this->alignPaste($tab, $text),
            TextWork::RELOAD_LEFT => $this->reload($tab, $text, Side::LEFT),
            TextWork::RELOAD_RIGHT => $this->reload($tab, $text, Side::RIGHT),
        };

        $this->workspace->touch($tab);
    }

    private function read(Tab $tab, TextComparison $text): void
    {
        if (! is_null($text->lost)) {
            $this->recover($tab, $text, $text->lost);

            return;
        }

        $source = $text->editing?->source() ?? new PairSource($this->toRead($text, Side::LEFT), $this->toRead($text, Side::RIGHT), $text->session->settings->comparison);

        $this->submit($tab, $text, fn () => ($this->reading)($source), fn (OpenedPair $opened) => $this->opened($text, $opened));
    }

    private function recover(Tab $tab, TextComparison $text, LostComparison $lost): void
    {
        $source = new RecoverySource(
            $text->path(Side::LEFT),
            $text->path(Side::RIGHT),
            $lost->record(Side::LEFT),
            $lost->record(Side::RIGHT),
            $text->session->settings->comparison,
        );

        $this->submit($tab, $text, fn () => ($this->recovering)($source), function (RecoveredPair $pair) use ($text): void {
            $text->finish($pair->seconds);
            $text->load($pair->open());
            $this->showFirstDifference($text);
            $text->notify(implode(' ', $pair->notices) ?: ($pair->unsaved === [] ? null : 'This is the text that was recovered. It is not saved yet.'));
        });
    }

    /**
     * The path of a side's file, or none while that is still to be made.
     */
    private function toRead(TextComparison $text, Side $side): string
    {
        $path = $text->path($side);

        return $text->isNew($side) && new TextFile($path, null)->isNew() ? '' : $path;
    }

    private function align(Tab $tab, TextComparison $text, PendingAlignment $lines): void
    {
        $this->submit($tab, $text, fn () => ($this->aligning)($lines), fn (FoundAlignment $found) => $this->aligned($text, $found));
    }

    private function alignPaste(Tab $tab, TextComparison $text): void
    {
        // An undo may have taken the pasted text out again before this.
        if (is_null($lines = $text->editing->pasteAlignment())) {
            $text->finish();
            $text->goOn();

            return;
        }

        $this->align($tab, $text, $lines);
    }

    private function reload(Tab $tab, TextComparison $text, Side $side): void
    {
        $pending = $text->editing->sideReload($side, $text->takeToRead($side));

        $this->submit($tab, $text, fn () => ($this->reloading)($pending), fn (FinishedReload|string $reload) => $this->reloaded($text, $side, $reload));
    }

    /**
     * @param  Closure(): ShouldPool  $gig
     * @param  Closure(mixed): void  $take  Given what the gig answered with.
     */
    private function submit(Tab $tab, TextComparison $text, Closure $gig, Closure $take): void
    {
        $failed = fn (Throwable $reason) => $this->deliver($tab, $text, function () use ($text, $reason): void {
            $text->finish();
            $text->notify("The files could not be compared: {$reason->getMessage()}");
        });

        try {
            $this->pool->submit($gig())->then(fn (mixed $answer) => $this->deliver($tab, $text, fn () => $take($answer)), $failed);
        } catch (Throwable $reason) {
            $failed($reason);
        }
    }

    /**
     * Do something with an answer on the loop's next turn, if the tab still shows the comparison it is
     * for. What a promise's callback throws is seen by nobody.
     *
     * @param  Closure(): void  $take
     */
    private function deliver(Tab $tab, TextComparison $text, Closure $take): void
    {
        if ($this->hasStopped) {
            return;
        }

        $this->loop->at(0.0, function () use ($tab, $text, $take): void {
            if (isset($this->followed[$tab->id]) && $tab->content === $text) {
                $take();
                $text->goOn();
                $this->workspace->touch($tab);
            }
        });
    }

    private function opened(TextComparison $text, OpenedPair $opened): void
    {
        $text->finish($opened->seconds);

        if (is_null($opened->pair)) {
            // Files that were read before stay as they are, and only the notice says what went wrong.
            is_null($text->editing)
                ? $text->fail($opened->leftError, $opened->rightError)
                : $text->notify(implode(' ', array_filter([$opened->leftError, $opened->rightError])));

            return;
        }

        if (is_null($text->editing)) {
            $editing = new EditableComparison($opened->pair);

            foreach (Side::cases() as $side) {
                if ($editing->path($side) === '' && $text->path($side) !== '') {
                    $editing->placeAt($side, $text->path($side));
                }
            }

            $text->load($editing);
            $this->showFirstDifference($text);
        } elseif ($text->editing->reload($opened->pair)) {
            $text->replaced();
        } else {
            $text->notify('The files were not read again, because the text was changed meanwhile.');

            return;
        }

        $text->notify($this->warning($text));
    }

    private function aligned(TextComparison $text, FoundAlignment $found): void
    {
        $line = $text->selection->position($text->editing->comparison)->line;
        $text->finish();

        if (! $text->editing->apply($found)) {
            $text->notify('The files were not compared again, because the text was changed meanwhile.');

            return;
        }

        $text->replaced($line);

        // The rows of a paste are part of its step, and a redo comes back to the caret among them.
        if (! is_null($found->range)) {
            $text->editing->attach(null, $text->viewpoint());
        }
    }

    /**
     * @param  FinishedReload|string  $reload  The side, or why its file could not be read.
     */
    private function reloaded(TextComparison $text, Side $side, FinishedReload|string $reload): void
    {
        $text->finish();
        $name = basename($text->path($side));
        $before = $text->editing->file($side)->chosen;

        if (is_string($reload)) {
            $text->notify($reload);
        } elseif ($text->editing->applyReload($reload)) {
            $text->replaced();
            $text->notify($this->warning($text) ?? ($reload->file->chosen === $before
                ? "“{$name}” was changed by another program, and has been read again."
                : "“{$name}” is read as {$reload->document->encoding->title()} now."));
        } else {
            $text->notify("“{$name}” was not read again, because the text was changed meanwhile.");
        }
    }

    private function showFirstDifference(TextComparison $text): void
    {
        $first = $text->differences->nextSection(-1, 1, $text->rows);

        if (! is_null($first)) {
            $text->selection->place(Side::LEFT, $first->from);
            $text->viewport->scrollTo($text->rows->topOf($first->from) - 3);
        }
    }

    /**
     * What to know about the files before working on them, or null.
     */
    private function warning(TextComparison $text): ?string
    {
        $warnings = [];

        foreach (Side::cases() as $side) {
            $document = $text->editing->comparison->document($side);
            $name = basename($text->path($side));

            if (! is_null($document->firstDamagedLine)) {
                $line = $document->firstDamagedLine + 1;
                $warnings[] = "{$name} holds bytes that are not {$document->encoding->value}, first on line {$line}. It can only be read, until its encoding is chosen above it.";
            } elseif ($document->isBinary) {
                $warnings[] = "{$name} looks like a binary file. It is compared as text.";
            }
        }

        return $warnings ? implode(' ', $warnings) : null;
    }
}
