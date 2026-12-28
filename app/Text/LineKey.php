<?php

namespace App\Text;

/**
 * What aligning two files knows of a line. Lines match when their key texts are equal, which is
 * less strict than being the same: another indentation still matches.
 *
 * The key text is what is compared, never a hash of it alone. It can be used as an array key to
 * look lines up or number them, since PHP checks the text behind its own hash.
 */
readonly class LineKey
{
    /**
     * @param  string  $text  The important characters, or the whole raw text of an unimportant line.
     */
    public function __construct(
        public string $text,
        public bool $isImportant,
        public int $weight,
    ) {}

    public static function of(string $text, Importance $importance): self
    {
        $key = $importance->importantText($text);
        $important = $key !== '';

        return new self($important ? $key : $text, $important, LineWeight::of($text, $important));
    }

    public function matches(self $other): bool
    {
        return $this->text === $other->text;
    }
}
