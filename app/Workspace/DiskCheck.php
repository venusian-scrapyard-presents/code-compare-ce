<?php

namespace App\Workspace;

use App\Text\Saving\FileChange;
use App\Text\Saving\FileStamp;
use App\Text\Side;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use WeakMap;

/**
 * Looks whether another program changed the files of a text comparison, whenever its tab becomes the
 * active one or its window comes to the front, and asks whether to read them again: the one that changed,
 * or with two either of them or both.
 *
 * The user is asked once for each time a file is found changed. A side that is not read again keeps what
 * it has, unsaved text included.
 */
class DiskCheck
{
    /** @var array<int, true> The tabs whose files are to be looked at once nothing is being done to them, by id. */
    private array $due = [];

    /** @var array<int, list<Side>> The sides still to be read again, by the tab's id. */
    private array $left = [];

    /** @var WeakMap<TextComparison, array<string, FileStamp|true>> What the user knows of already, by side: the file as it was when they were asked, or that it is gone. */
    private WeakMap $known;

    public function __construct(
        private readonly Workspace $workspace,
        private readonly Questions $questions,
        private readonly LoopInterface $loop,
    ) {
        $this->known = new WeakMap;
        $workspace->onChange($this->heard(...));
    }

    public function check(Tab $tab): void
    {
        if ($tab->content instanceof TextComparison && ! is_null($tab->content->editing)) {
            $this->due[$tab->id] = true;
            $this->goOn($tab);
        }
    }

    private function heard(Change $change, Tab $tab): void
    {
        if ($change === Change::CLOSED || $change === Change::REPLACED) {
            unset($this->due[$tab->id], $this->left[$tab->id]);
        } elseif ($change === Change::ACTIVATED) {
            // Everyone hears that the tab is the active one before something in it changes.
            $this->loop->at(0.0, function () use ($tab): void {
                if ($this->workspace->active === $tab) {
                    $this->check($tab);
                }
            });
        } else {
            $this->goOn($tab);
        }
    }

    /**
     * Read the next side again, and then look at the files if that is due, unless something is being done
     * to the texts or the user is being asked something. It goes on when that is over.
     */
    private function goOn(Tab $tab): void
    {
        $text = $tab->content;

        if (! $text instanceof TextComparison) {
            return;
        }

        while (! empty($this->left[$tab->id]) && ! $text->isBusy() && ! $this->questions->isAsking()) {
            $text->ask(TextWork::reload(array_shift($this->left[$tab->id])));
            $this->workspace->touch($tab);
        }

        if (empty($this->left[$tab->id]) && isset($this->due[$tab->id]) && ! is_null($text->editing) && ! $text->isBusy() && ! $this->questions->isAsking()) {
            unset($this->due[$tab->id]);
            $this->look($tab, $text);
        }
    }

    private function look(Tab $tab, TextComparison $text): void
    {
        $known = $this->known[$text] ?? [];
        $changed = [];

        foreach (Side::cases() as $side) {
            if ($text->path($side) === '') {
                continue;
            }

            $change = $text->editing->checkFile($side);

            if ($change === FileChange::NONE) {
                unset($known[$side->name]);

                continue;
            }

            $now = FileStamp::of($text->path($side)) ?? true;

            if (isset($known[$side->name]) && $known[$side->name] == $now) {
                continue;
            }

            $known[$side->name] = $now;

            if ($change === FileChange::GONE) {
                $name = basename($text->path($side));
                $text->notify("“{$name}” is no longer on disk. Its text is kept here, and saving makes the file again.");
                $this->workspace->touch($tab);
            } else {
                $changed[] = $side;
            }
        }

        $this->known[$text] = $known;

        if ($changed !== []) {
            $this->askAbout($tab, $text, $changed);
        }
    }

    /**
     * @param  non-empty-list<Side>  $sides  Those whose files have changed.
     */
    private function askAbout(Tab $tab, TextComparison $text, array $sides): void
    {
        $unsaved = array_values(array_filter($sides, $text->editing->isModified(...)));
        $word = fn (Side $side) => strtolower($side->name);

        if (count($sides) === 1) {
            $name = basename($text->path($sides[0]));
            $message = "“{$name}” has changed on disk. Read it again?";
            $detail = 'Another program has changed the file in '.dirname($text->path($sides[0])).'.';
            $choices = ['Reload' => $sides];
        } else {
            $message = 'Both files have changed on disk. Read them again?';
            $detail = 'Another program has changed “'.basename($text->path(Side::LEFT)).'” on the left and “'.basename($text->path(Side::RIGHT)).'” on the right.';
            $choices = ['Reload Both' => $sides, 'Reload Left' => [Side::LEFT], 'Reload Right' => [Side::RIGHT]];
        }

        // Return keeps unsaved text, and reads again where there is none to lose.
        if ($unsaved !== []) {
            $detail .= ' Reading the '.implode(' or the ', array_map($word, $unsaved)).' side again loses what was changed here and not saved.';
            $choices = ['Keep Mine' => [], ...$choices];
        } else {
            $choices = [...$choices, 'Not Now' => []];
        }

        $this->questions->ask(new Question($message, $detail, array_keys($choices)), function (int $answer) use ($tab, $text, $choices): void {
            if ($tab->content === $text) {
                $this->left[$tab->id] = array_values($choices)[$answer];
                $this->goOn($tab);
            }
        });
    }
}
