<?php

namespace App\Text\Keeping;

use App\Text\Line;
use App\Text\LineEnding;
use App\Text\Viewing\Ruler;
use WeakReference;

/**
 * The lines of a text as it was read, which are made when they are asked for. They come in blocks of 128. Of each
 * block only the place where it begins is always known; the lines of the blocks used last are held, and the others
 * are read from the text again.
 *
 * As long as anyone holds a line, the same object is given for it.
 */
class LineBlocks
{
    /** @var array<int, list<Line>> The blocks that are held, the one used longest ago first. */
    private array $held = [];

    /** @var list<Line> The block that was asked for last, and its number. */
    private array $current = [];

    private int $currentBlock = -1;

    /** @var array<int, WeakReference<Line>> Lines that someone may still have although their block was let go of, by their number. */
    private array $elsewhere = [];

    /** @var array<int, float> How wide the widest line is, by the tab stop. */
    private array $widths = [];

    /**
     * @param  list<int>  $begins  Where each block begins in the text, with one more entry for the end.
     * @param  list<int>  $longest  The most columns a line of each block can have, without what its tabs add.
     * @param  list<int>  $tabs  The most tabs a line of each block has.
     * @param  array<string, int>  $styles  How many lines end in each style, under the style's own ending.
     * @param  int  $size  How many lines a block has.
     * @param  int  $most  How many blocks are held at a time.
     */
    private function __construct(
        private readonly PrivateCopy $copy,
        private readonly array $begins,
        private readonly array $longest,
        private readonly array $tabs,
        public readonly array $styles,
        public readonly int $count,
        public readonly int $size,
        private readonly int $most,
    ) {}

    /**
     * @param  string  $text  In UTF-8, with its line endings.
     * @param  int|null  $inMemory  The longest text that is held in memory, in bytes.
     */
    public static function of(string $text, int $size = 128, int $most = 256, ?int $inMemory = null): self
    {
        return self::from([$text], $size, $most, $inMemory);
    }

    /**
     * @param  iterable<string>  $pieces  The text a piece at a time. Each but the last ends where a line ends.
     */
    public static function from(iterable $pieces, int $size = 128, int $most = 256, ?int $inMemory = null): self
    {
        $copy = is_null($inMemory) ? PrivateCopy::begin() : PrivateCopy::begin($inMemory);
        $begins = [0];
        $longest = $tabs = [];
        $styles = [LineEnding::WINDOWS->value => 0, LineEnding::UNIX->value => 0, LineEnding::MACINTOSH->value => 0];
        $count = 0;
        $rest = '';

        foreach ($pieces as $piece) {
            $copy->add($piece);
            $windows = substr_count($piece, "\r\n");
            $styles[LineEnding::WINDOWS->value] += $windows;
            $styles[LineEnding::UNIX->value] += substr_count($piece, "\n") - $windows;
            $styles[LineEnding::MACINTOSH->value] += substr_count($piece, "\r") - $windows - substr_count($piece, "\r\r\n");
            $rest .= $piece;
            $at = 0;

            // One line ending after another, as `split()` takes them, so many that a block is full. None is taken in
            // two to make up the number.
            while (preg_match("/\\G(?>[^\\r\\n]*+(?>\\r?\\r\\n|\\n|\\r)){{$size}}/", $rest, $found, 0, $at) === 1) {
                [$longest[], $tabs[]] = self::measure(self::texts($found[0]), $found[0]);
                $begins[] = array_last($begins) + strlen($found[0]);
                $at += strlen($found[0]);
                $count += $size;
            }

            $rest = substr($rest, $at);
        }

        $texts = preg_split('/\r?\r\n|\n|\r/', $rest);
        [$longest[], $tabs[]] = self::measure($texts, $rest);
        $begins[] = $copy->length();

        return new self($copy, $begins, $longest, $tabs, array_filter($styles), $count + count($texts), $size, $most);
    }

    /**
     * The line with a number, of which there is one.
     */
    public function line(int $number): Line
    {
        $block = intdiv($number, $this->size);

        if ($block !== $this->currentBlock) {
            $this->current = $this->held[$block] ?? $this->load($block);
            $this->currentBlock = $block;
            unset($this->held[$block]);
            $this->held[$block] = $this->current;
        }

        return $this->current[$number % $this->size];
    }

    /**
     * The text of a stretch of lines with their endings, a piece at a time. Whole blocks are not taken apart.
     *
     * @return iterable<string>
     */
    public function pieces(int $from, int $count): iterable
    {
        for ($end = $from + $count; $from < $end; $from = $next) {
            $block = intdiv($from, $this->size);
            $next = min($end, ($block + 1) * $this->size);

            if ($from === $block * $this->size && $next === min($this->count, ($block + 1) * $this->size)) {
                yield $this->raw($block);

                continue;
            }

            $piece = '';

            for ($number = $from; $number < $next; $number++) {
                $line = $this->line($number);
                $piece .= $line->text.$line->ending->value;
            }

            yield $piece;
        }
    }

    /**
     * The text of each line of a stretch without its ending, in order. No line is made for it, so that going over
     * all of a long text leaves the held blocks as they are.
     *
     * @return iterable<string>
     */
    public function textsOf(int $from, int $count): iterable
    {
        for ($end = $from + $count; $from < $end; $from = $next) {
            $block = intdiv($from, $this->size);
            $next = min($end, ($block + 1) * $this->size);
            $texts = preg_split('/\r?\r\n|\n|\r/', $this->raw($block));

            for ($number = $from; $number < $next; $number++) {
                yield $texts[$number % $this->size];
            }
        }
    }

    /**
     * How many of the first lines are the very same in another text. Only whole blocks are looked at, and never the
     * last of either.
     */
    public function sharedStart(self $other): int
    {
        $most = min(count($this->longest), count($other->longest)) - 1;

        for ($block = 0; $block < $most; $block++) {
            if ($this->begins[$block + 1] !== $other->begins[$block + 1] || $this->raw($block) !== $other->raw($block)) {
                break;
            }
        }

        return max(0, $block) * $this->size;
    }

    /**
     * How wide the widest line is. Only blocks that may have a wider line than those before are looked into.
     */
    public function widest(Ruler $ruler): float
    {
        return $this->widths[$ruler->tabStop] ??= $this->measured($ruler);
    }

    private function measured(Ruler $ruler): float
    {
        $bounds = [];

        foreach ($this->longest as $block => $columns) {
            $bounds[$block] = $columns + ($ruler->tabStop - 1) * $this->tabs[$block];
        }

        arsort($bounds);
        $widest = 0.0;

        foreach ($bounds as $block => $bound) {
            if ($bound * $ruler->cell <= $widest) {
                break;
            }

            $widest = max($widest, $ruler->widest(preg_split('/\r?\r\n|\n|\r/', $this->raw($block))));
        }

        return $widest;
    }

    /**
     * How long the text is as it was read, in bytes.
     */
    public function length(): int
    {
        return $this->copy->length();
    }

    public function giveAway(): void
    {
        $this->copy->giveAway();
    }

    /**
     * @return list<Line>
     */
    private function load(int $block): array
    {
        if (count($this->held) >= $this->most) {
            $this->letGo(array_key_first($this->held));
        }

        $parts = preg_split('/(\r?\r\n|\n|\r)/', $this->raw($block), flags: PREG_SPLIT_DELIM_CAPTURE);
        $number = $block * $this->size;
        $lines = [];

        for ($part = 0, $end = count($parts); $part < $end; $part += 2, $number++) {
            // What follows the last ending of a block is the next one's.
            if (isset($parts[$part + 1]) || $block === count($this->longest) - 1) {
                $known = $this->elsewhere === [] ? null : ($this->elsewhere[$number] ?? null)?->get();
                unset($this->elsewhere[$number]);
                $lines[] = $known ?? new Line($parts[$part], LineEnding::from($parts[$part + 1] ?? ''));
            }
        }

        return $lines;
    }

    /**
     * Hold a block no longer. Those of its lines that someone else has are remembered as the same lines.
     */
    private function letGo(int $block): void
    {
        $number = $block * $this->size;
        $lines = array_map(WeakReference::create(...), $this->held[$block]);
        unset($this->held[$block]);

        foreach ($lines as $place => $line) {
            if (! is_null($line->get())) {
                $this->elsewhere[$number + $place] = $line;
            }
        }
    }

    private function raw(int $block): string
    {
        return $this->copy->read($this->begins[$block], $this->begins[$block + 1] - $this->begins[$block]);
    }

    /**
     * @return list<string> The text of each line of a full block.
     */
    private static function texts(string $block): array
    {
        return array_slice(preg_split('/\r?\r\n|\n|\r/', $block), 0, -1);
    }

    /**
     * @param  non-empty-list<string>  $texts
     * @return array{int, int} The most columns and the most tabs of a line.
     */
    private static function measure(array $texts, string $all): array
    {
        return [
            max(array_map(mb_check_encoding($all, 'ASCII')
                ? strlen(...)
                // A character takes two columns at the most, and no more than it has bytes.
                : fn (string $text) => min(strlen($text), 2 * mb_strlen($text, 'UTF-8')), $texts)),
            str_contains($all, "\t") ? max(array_map(fn (string $text) => substr_count($text, "\t"), $texts)) : 0,
        ];
    }

    public function __serialize(): array
    {
        return [$this->copy, $this->begins, $this->longest, $this->tabs, $this->styles, $this->count, $this->size, $this->most];
    }

    public function __unserialize(array $data): void
    {
        [$this->copy, $this->begins, $this->longest, $this->tabs, $this->styles, $this->count, $this->size, $this->most] = $data;
    }
}
