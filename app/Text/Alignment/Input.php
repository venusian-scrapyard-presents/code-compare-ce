<?php

namespace App\Text\Alignment;

use App\Text\Document;
use App\Text\Settings;

/**
 * The two files as an aligner sees them: each side's lines with their key text numbered, and the
 * settings and numbers the alignment goes by.
 */
readonly class Input
{
    public function __construct(
        public Lines $left,
        public Lines $right,
        public Settings $settings = new Settings,
        public Tuning $tuning = new Tuning,
    ) {}

    /**
     * @param  int  $shared  How many of the first lines are left out on both sides.
     */
    public static function of(Document $left, Document $right, Settings $settings = new Settings, int $shared = 0): self
    {
        $numbers = new KeyNumbers;

        return new self(
            Lines::of($left, $settings->importance, $numbers, $shared),
            Lines::of($right, $settings->importance, $numbers, $shared),
            $settings,
        );
    }

    /**
     * @param  list<string>  $left  The text of each left line, without its ending.
     * @param  list<string>  $right
     */
    public static function ofTexts(array $left, array $right, Settings $settings = new Settings): self
    {
        $numbers = new KeyNumbers;

        return new self(
            Lines::of($left, $settings->importance, $numbers),
            Lines::of($right, $settings->importance, $numbers),
            $settings,
        );
    }

    /**
     * The same files without their first lines, with nothing worked out yet.
     */
    public function from(int $left, int $right): self
    {
        $numbers = new KeyNumbers;

        return new self($this->left->from($left, $numbers), $this->right->from($right, $numbers), $this->settings, $this->tuning);
    }

    /**
     * Have every line of both sides worked out, for an aligner that looks at them all at once.
     */
    public function reachEnd(): self
    {
        $this->left->reach($this->left->count);
        $this->right->reach($this->right->count);

        return $this;
    }
}
