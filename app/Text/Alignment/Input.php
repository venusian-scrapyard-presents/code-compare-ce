<?php

namespace App\Text\Alignment;

use App\Text\Document;
use App\Text\Line;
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

    public static function of(Document $left, Document $right, Settings $settings = new Settings): self
    {
        $text = fn (Line $line) => $line->text;

        return self::ofTexts(array_map($text, $left->lines()), array_map($text, $right->lines()), $settings);
    }

    /**
     * @param  list<string>  $left  The text of each left line, without its ending.
     * @param  list<string>  $right
     */
    public static function ofTexts(array $left, array $right, Settings $settings = new Settings): self
    {
        $numbers = [];

        return new self(
            Lines::of($left, $settings->importance, $numbers),
            Lines::of($right, $settings->importance, $numbers),
            $settings,
        );
    }
}
