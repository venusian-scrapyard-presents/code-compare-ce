<?php

namespace App\Workspace\Forms;

use App\Text\Alignment\AlignmentMode;
use App\Text\Settings;

/**
 * How two texts are to be compared: which differences count, and how lines are put side by side.
 */
class RulesForm implements Form
{
    /** How many lines ahead are looked at, as it is typed. */
    public string $skew;

    /** Whether new text comparisons are to begin with these rules. */
    public bool $isForNew = false;

    /**
     * @param  Settings  $settings  What it begins with.
     * @param  bool  $losesHistory  Whether there is something that could no longer be undone.
     */
    public function __construct(
        public Settings $settings,
        public readonly bool $losesHistory = false,
    ) {
        $this->skew = (string) $settings->skewTolerance;
    }

    public function weigh(bool ...$changes): void
    {
        $this->settings = $this->settings->with(importance: $this->settings->importance->with(...$changes));
    }

    public function change(AlignmentMode|bool ...$changes): void
    {
        $this->settings = $this->settings->with(...$changes);
    }

    /**
     * Go back to the rules the app comes with.
     */
    public function reset(): void
    {
        $this->settings = new Settings(ignoreUnimportant: $this->settings->ignoreUnimportant);
        $this->skew = (string) $this->settings->skewTolerance;
    }

    /**
     * Whether the way lines are aligned looks a number of lines ahead.
     */
    public function looksAhead(): bool
    {
        return in_array($this->settings->alignment, [AlignmentMode::STANDARD, AlignmentMode::PATIENCE], true);
    }

    /**
     * Whether lines that are left over can be paired by how alike they are.
     */
    public function canPairByCloseness(): bool
    {
        return $this->looksAhead() && ! $this->settings->neverAlignDifferences;
    }

    /**
     * The rules as they were filled in. A number that does not count for the chosen way, and is none, stays as it was.
     */
    public function rules(): Settings
    {
        return is_null($this->lines()) ? $this->settings : $this->settings->with(skewTolerance: $this->lines());
    }

    public function problem(): ?string
    {
        return $this->looksAhead() && is_null($this->lines()) ? 'The number of lines to look ahead is from 1 to 30,000.' : null;
    }

    public function canStart(): bool
    {
        return is_null($this->problem());
    }

    private function lines(): ?int
    {
        $typed = str_replace([',', ' '], '', $this->skew);
        $lines = ctype_digit($typed) ? (int) substr($typed, 0, 9) : 0;

        return $lines >= 1 && $lines <= 30_000 ? $lines : null;
    }
}
