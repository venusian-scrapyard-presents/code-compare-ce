<?php

namespace App\Drawing;

use Closure;
use Surface\Contracts\Fonts\SetLine;
use Surface\Fonts\Text;

/**
 * Sets lines of text in one font and size, and cuts those that do not fit. Lines are kept, since most of
 * what is on screen was there a moment ago.
 */
class Lettering
{
    /** @var array<string, SetLine|null> */
    private array $lines = [];

    /** @var array<string, string> Cut texts, by the room and the whole text. */
    private array $cuts = [];

    /**
     * @param  Closure(string): ?SetLine  $set
     * @param  int  $keep  How many lines are kept before starting over.
     */
    public function __construct(
        private readonly Closure $set,
        private readonly int $keep = 4000,
    ) {}

    /**
     * Lettering in a font of config/fonts.php, at the toolkit's size for it.
     */
    public static function in(string $font): self
    {
        $size = (float) config("toolkit.text.{$font}");

        return new self(fn (string $text) => Text::line($text, $font, $size));
    }

    /**
     * The text as a line, or null when it cannot be set.
     */
    public function line(string $text): ?SetLine
    {
        // An array turns a key like "12" into a number, so each has a letter before it.
        if (! array_key_exists("t{$text}", $this->lines)) {
            if (count($this->lines) >= $this->keep) {
                [$this->lines, $this->cuts] = [[], []];
            }

            $this->lines["t{$text}"] = $text === '' ? null : ($this->set)(self::readable($text));
        }

        return $this->lines["t{$text}"];
    }

    public function width(string $text): float
    {
        return $this->line($text)?->advance() ?? 0.0;
    }

    public function fits(string $text, float $room): bool
    {
        return $this->width($text) <= $room;
    }

    /**
     * The text, or as much of its beginning as fits before an ellipsis. Nothing when not even one
     * character does.
     */
    public function cut(string $text, float $room): string
    {
        if ($this->fits($text, $room)) {
            return $text;
        }

        return $this->cuts["{$room} {$text}"] ??= $this->findCut(self::readable($text), $room);
    }

    private function findCut(string $text, float $room): string
    {
        [$fits, $tooLong] = [0, mb_strlen($text)];

        while ($tooLong - $fits > 1) {
            $middle = intdiv($fits + $tooLong, 2);

            // These are only tried, so they are not kept.
            if ((($this->set)(mb_substr($text, 0, $middle).'…')?->advance() ?? 0.0) <= $room) {
                $fits = $middle;
            } else {
                $tooLong = $middle;
            }
        }

        return $fits === 0 ? '' : mb_substr($text, 0, $fits).'…';
    }

    /**
     * A name as text that can be shown: a file may be named with bytes that are none, or with a line break.
     */
    private static function readable(string $text): string
    {
        return preg_replace('/\p{Cc}/u', '␣', mb_scrub($text, 'UTF-8'));
    }
}
