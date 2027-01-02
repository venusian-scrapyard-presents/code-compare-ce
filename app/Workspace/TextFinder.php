<?php

namespace App\Workspace;

use App\Text\Searching\Hit;
use App\Text\Searching\Pattern;
use App\Text\Searching\Query;
use App\Text\Searching\Search;
use App\Text\Searching\SearchFailed;
use App\Text\Side;
use App\Workspace\Forms\FindForm;
use Closure;
use Generator;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * Finds text in the lines of a comparison that are shown, and replaces it. What was searched for last is the same
 * for every tab, so that a search goes on in the next file.
 *
 * A search does a part of its work in each turn of the loop. It is over when the text changed meanwhile, the tab
 * shows something else, the user went somewhere else in it, or another search began.
 */
class TextFinder
{
    public private(set) Query $query;

    /** Counts up with every search that begins. */
    private int $searches = 0;

    /**
     * @param  int  $most  The most lines that are replaced at once.
     */
    public function __construct(
        private readonly Workspace $workspace,
        private readonly TextQuestion $question,
        private readonly Questions $questions,
        private readonly Clipboard $clipboard,
        private readonly LoopInterface $loop,
        private readonly int $most = 500_000,
    ) {
        $this->query = new Query;
    }

    /**
     * Ask what to search for. It begins with what is selected in one line, or with what was searched for last.
     *
     * @param  bool  $isReplacing  Whether to ask for a replacement too.
     */
    public function ask(Tab $tab, bool $isReplacing = false): void
    {
        if ($this->question->isAsking() || $this->questions->isAsking()) {
            return;
        }

        $selected = $this->selected($tab);
        $query = is_null($selected) || $this->query->isExpression ? $this->query : $this->query->with(text: $selected);
        $form = new FindForm($query, $isReplacing);

        $this->question->ask(TextDialog::FIND, $form, function (bool $agreed) use ($tab, $form): void {
            if (! $agreed) {
                return;
            }

            $this->query = $form->query;
            $form->replacesAll ? $this->replaceAll($tab) : $this->find($tab, 1, isNew: true);
        });
    }

    /**
     * Take what is selected as what to search for.
     */
    public function useSelection(Tab $tab): void
    {
        if (! is_null($selected = $this->selected($tab))) {
            $this->query = $this->query->with(text: $selected, isExpression: false);
            $this->tell($tab, "Find Next goes to “{$this->shortened($selected)}”.");
        }
    }

    /**
     * Whether there is text selected in one line.
     */
    public function hasSelection(Tab $tab): bool
    {
        return ! is_null($this->selected($tab));
    }

    /**
     * Go to the next match, or to the one before for -1.
     *
     * @param  bool  $isNew  Whether a match that is selected already is found too.
     */
    public function find(Tab $tab, int $direction, bool $isNew = false): void
    {
        $this->run($tab, $this->query->sides->sides(), function (TextComparison $text, Search $search) use ($direction, $isNew): Generator {
            $selection = $text->selection;
            [$row, $offset] = $selection->ends()[($direction > 0) !== $isNew ? 1 : 0];

            // With whole rows selected the search leaves them, unless it only begins there.
            if ($direction > 0 && ! $isNew && ($selection->isOfRows() || ! $text->display->fullEdit)) {
                $offset = PHP_INT_MAX;
            }

            return $search->next($selection->side, $row, $offset, $direction, $this->query->wraps);
        }, fn (?Hit $hit) => $this->found($tab, $hit, $direction));
    }

    /**
     * Replace the match that is selected, and go to the next. With something else selected, only go there.
     */
    public function replace(Tab $tab): void
    {
        if (is_null($pattern = $this->pattern($tab))) {
            return;
        }

        new TextEditor($this->workspace, $tab, $this->clipboard, $this->questions)->replaceMatch(
            $pattern,
            fn () => $this->find($tab, 1),
        );
        $this->workspace->touch($tab);
    }

    /**
     * Replace every match in the lines that are shown, in one step. A side that cannot be edited is left out.
     */
    public function replaceAll(Tab $tab): void
    {
        $editing = $tab->content->editing;
        $sides = array_values(array_filter($this->query->sides->sides(), fn (Side $side) => ! $editing->isReadOnly($side)));

        if ($sides === []) {
            $this->tell($tab, $editing->whyReadOnly($this->query->sides->sides()[0]));

            return;
        }

        $this->run($tab, $sides, fn (TextComparison $text, Search $search) => $search->all(), function (array $found) use ($tab, $sides): void {
            [$lines, $count] = $found;
            $many = array_sum(array_map(count(...), $lines));

            if ($count === 0 || $many > $this->most) {
                $this->tell($tab, $count === 0 ? $this->notFound() : 'There are matches in '.number_format($many).' lines, and no more than '
                    .number_format($this->most).' can be changed at once. Show fewer lines, or search one side only.');

                return;
            }

            new TextEditor($this->workspace, $tab, $this->clipboard, $this->questions)->replaceMatches(
                $this->pattern($tab),
                $lines,
                fn () => $this->tell($tab, $this->replaced($tab->content, $count, $sides)),
            );
            $this->workspace->touch($tab);
        });
    }

    /**
     * Have a search done once nothing else is being done to the texts.
     *
     * @param  non-empty-list<Side>  $sides
     * @param  Closure(TextComparison, Search): Generator  $begin
     * @param  Closure(mixed): void  $take  Given what was found.
     */
    private function run(Tab $tab, array $sides, Closure $begin, Closure $take): void
    {
        if (is_null($pattern = $this->pattern($tab))) {
            return;
        }

        $number = ++$this->searches;

        $tab->content->whenFree(function () use ($tab, $sides, $pattern, $begin, $take, $number): void {
            $text = $tab->content;
            $text->notify(null);
            $text->editing->endRun();
            $work = $begin($text, new Search($text->editing->comparison, $text->rows, $pattern, $sides));
            $this->goOn($tab, $work, $take, $number, $this->stateOf($tab), isFirst: true);
        });
    }

    /**
     * @param  array<mixed>  $state  What the tab was like when the search began.
     */
    private function goOn(Tab $tab, Generator $work, Closure $take, int $number, array $state, bool $isFirst = false): void
    {
        if (! $isFirst && ($number !== $this->searches || $state !== $this->stateOf($tab))) {
            if ($tab->content instanceof TextComparison && $tab->content->notice === $this->searching()) {
                $this->tell($tab, null);
            }

            return;
        }

        try {
            $isFirst ? $work->current() : $work->next();
        } catch (SearchFailed $reason) {
            $this->tell($tab, $reason->getMessage());

            return;
        }

        if (! $work->valid()) {
            $tab->content->notify(null);
            $take($work->getReturn());

            return;
        }

        if ($isFirst) {
            $this->tell($tab, $this->searching());
        }

        $this->loop->at(0.0, fn () => $this->goOn($tab, $work, $take, $number, $state));
    }

    /**
     * What a search goes by, which ends it when it is another.
     *
     * @return array<mixed>
     */
    private function stateOf(Tab $tab): array
    {
        $text = $tab->content;

        if (! $text instanceof TextComparison || is_null($text->editing) || $this->workspace->tab($tab->id) !== $tab) {
            return [];
        }

        return [
            $text, $text->editing->comparison, $text->rows, $text->editing->revision(Side::LEFT), $text->editing->revision(Side::RIGHT),
            $text->selection->side, ...$text->selection->ends(),
        ];
    }

    private function found(Tab $tab, ?Hit $hit, int $direction): void
    {
        if (is_null($hit)) {
            $this->tell($tab, $this->notFound());

            return;
        }

        new TextBrowser($this->workspace, $tab)->goToMatch($hit);
        $this->tell($tab, match (true) {
            ! $hit->hasWrapped => null,
            $direction > 0 => 'The search reached the end, and went on from the start.',
            default => 'The search reached the start, and went on from the end.',
        });
    }

    private function pattern(Tab $tab): ?Pattern
    {
        try {
            return new Pattern($this->query);
        } catch (SearchFailed $reason) {
            $this->tell($tab, $reason->getMessage());

            return null;
        }
    }

    /**
     * What is selected, when that is a stretch of one line.
     */
    private function selected(Tab $tab): ?string
    {
        $text = $tab->content;

        if (is_null($text->selection) || $text->selection->isEmpty() || $text->selection->isOfRows()) {
            return null;
        }

        [[$row, $start], [$last, $end]] = $text->selection->ends();

        return $row !== $last ? null : substr($text->text($text->selection->side, $row), $start, $end - $start);
    }

    private function searching(): string
    {
        return "Searching for “{$this->shortened($this->query->text)}”…";
    }

    private function notFound(): string
    {
        return "“{$this->shortened($this->query->text)}” was not found.";
    }

    /**
     * @param  list<Side>  $sides  Those that were gone through.
     */
    private function replaced(TextComparison $text, int $count, array $sides): string
    {
        $left = array_diff(array_column($this->query->sides->sides(), 'name'), array_column($sides, 'name'));

        return implode(' ', array_filter([
            $count === 1 ? 'One match was replaced.' : number_format($count).' matches were replaced.',
            $left === [] ? '' : 'The '.strtolower(array_first($left)).' side can only be read.',
            $text->rows->hasAll() ? '' : 'Hidden lines were left as they are.',
        ]));
    }

    private function shortened(string $text): string
    {
        return mb_strlen($text) > 40 ? mb_substr($text, 0, 39).'…' : $text;
    }

    private function tell(Tab $tab, ?string $notice): void
    {
        $tab->content->notify($notice);
        $this->workspace->touch($tab);
    }
}
