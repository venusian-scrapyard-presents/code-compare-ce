<?php

namespace App\Text;

use App\Text\Keeping\FileText;
use App\Text\Keeping\LineBlocks;
use App\Text\Keeping\LineRanges;
use App\Text\Keeping\PrivateCopy;
use App\Text\Viewing\Ruler;
use Countable;
use InvalidArgumentException;
use OutOfRangeException;

/**
 * A file as lines, with what is needed to write it back as it was: its encoding, its byte order
 * mark and every line's own ending.
 *
 * Lines are counted from 0. There is always at least one, and the last is the only one without an
 * ending, so a file that ends with a newline has an empty last line. A document can be handed over by
 * a worker, which calls `giveAway()` first; a clone is a copy that later edits do not reach.
 *
 * However long the file is, only some of its lines are in memory at a time, besides those that edits put in.
 */
class Document implements Countable
{
    private LineRanges $lines;

    /** @var array<string, int> How many lines end in each style, under the style's own ending. */
    private array $styles;

    /**
     * @param  LineBlocks  $read  The lines as they were read.
     * @param  bool  $isBinary  Whether the file looked binary when it was read.
     * @param  int|null  $firstDamagedLine  The first line whose bytes the encoding could not take
     *                                      and give back, or null when there is none.
     * @param  PrivateCopy|null  $source  The bytes of a damaged file, which its lines cannot give back.
     */
    private function __construct(
        private readonly LineBlocks $read,
        public private(set) Encoding $encoding,
        public private(set) bool $hasByteOrderMark,
        public readonly bool $isBinary,
        public readonly ?int $firstDamagedLine,
        private readonly ?PrivateCopy $source,
    ) {
        $this->lines = new LineRanges($read);
        $this->styles = $read->styles;
    }

    public function __clone()
    {
        $this->lines = clone $this->lines;
    }

    /**
     * Read a file, in the given encoding or in the one its bytes show.
     *
     * @throws ReadFailed
     */
    public static function read(string $path, ?Encoding $encoding = null): self
    {
        clearstatcache(true, $path);

        if (! file_exists($path)) {
            throw ReadFailed::notFound($path);
        }

        // A pipe or a device is refused too: reading one may never end.
        if (! is_file($path)) {
            throw ReadFailed::notAFile($path);
        }

        $file = new FileText($path);
        $start = $file->start(65_536);

        return self::fromPieces(
            $start,
            $encoding ?? EncodingDetection::ofBlocks($start, $file->blocks()),
            $file->pieces(...),
        );
    }

    public static function fromBytes(string $bytes, ?Encoding $encoding = null): self
    {
        return self::fromPieces(
            $bytes,
            $encoding ?? EncodingDetection::detect($bytes),
            fn (Encoding $encoding, int $skip) => [substr($bytes, $skip)],
        );
    }

    /**
     * @param  string  $start  The first 64 KB of the bytes, or all there is.
     * @param  callable(Encoding, int): iterable<string>  $pieces  Gives the bytes, without a number of them at the
     *                                                            start, in pieces that end where a line does.
     */
    private static function fromPieces(string $start, Encoding $encoding, callable $pieces): self
    {
        $mark = $encoding->byteOrderMark();
        $hasMark = $mark !== '' && str_starts_with($start, $mark);
        $skip = $hasMark ? strlen($mark) : 0;
        $damaged = null;

        $blocks = LineBlocks::from((function () use ($pieces, $encoding, $skip, &$damaged): iterable {
            $lines = 0;

            foreach ($pieces($encoding, $skip) as $bytes) {
                $text = $encoding->decode($bytes);

                if (is_null($damaged)) {
                    $isWhole = $encoding->encode($text) === $bytes;
                    $damaged = $isWhole ? null : $lines + self::findDamage(self::split($text), $bytes, $encoding);
                    $lines += $isWhole ? self::countEndings($text) : 0;
                }

                yield $text;
            }
        })());

        $source = null;

        if (! is_null($damaged)) {
            $source = PrivateCopy::of($hasMark ? $mark : '');

            foreach ($pieces($encoding, $skip) as $bytes) {
                $source->add($bytes);
            }
        }

        return new self($blocks, $encoding, $hasMark, BinaryCheck::isBinary($start, $encoding), $damaged, $source);
    }

    private static function countEndings(string $text): int
    {
        // A LF ends a line, and so does a CR that no LF follows, but for the first of two before one.
        return substr_count($text, "\n") + substr_count($text, "\r") - substr_count($text, "\r\n") - substr_count($text, "\r\r\n");
    }

    /**
     * A document of text that is not in a file, to be written in an encoding.
     *
     * @param  string  $text  In UTF-8, with its line endings.
     */
    public static function ofText(string $text, Encoding $encoding, bool $hasByteOrderMark): self
    {
        return new self(LineBlocks::of($text), $encoding, $hasByteOrderMark, BinaryCheck::isBinary($text, $encoding), null, null);
    }

    public function count(): int
    {
        return $this->lines->count();
    }

    /**
     * All of the text in UTF-8, with the line endings.
     */
    public function text(): string
    {
        $text = '';

        foreach ($this->lines->pieces() as $piece) {
            $text .= $piece;
        }

        return $text;
    }

    /**
     * A stretch of lines, or all of them, which for a long file is more than one wants.
     *
     * @return list<Line>
     */
    public function lines(int $from = 0, ?int $count = null): array
    {
        return $this->lines->slice($from, $count ?? count($this));
    }

    public function line(int $index): Line
    {
        return $this->lines->line($index) ?? throw $this->noLine($index);
    }

    /**
     * The text of each line of a stretch without its ending, one after another. It is the way to go over a long file.
     *
     * @return iterable<string>
     */
    public function texts(int $from = 0, ?int $count = null): iterable
    {
        return $this->lines->texts($from, $count ?? count($this));
    }

    /**
     * The lines that edits put in, by their number. The others are as they were read.
     *
     * @return iterable<int, Line>
     */
    public function linesPutIn(): iterable
    {
        return $this->lines->putIn();
    }

    /**
     * Hold some lines as if an edit had put them in, each as the object it is now.
     *
     * @param  list<int>  $numbers  In rising order.
     */
    public function hold(array $numbers): void
    {
        foreach ($numbers as $number) {
            $this->lines->splice($number, 1, [$this->line($number)]);
        }
    }

    /**
     * How many of the first lines are the very same in another document, as far as that is known without
     * looking at each.
     */
    public function sharedStart(self $other): int
    {
        return $this->lines->sharedStart($other->lines);
    }

    /**
     * How wide the widest line is. For a long file it may be that of a line that was there when it was read.
     *
     * @param  int  $exactUpTo  The most lines that are all looked at.
     */
    public function widest(Ruler $ruler, int $exactUpTo = 20_000): float
    {
        return count($this) <= $exactUpTo
            ? $ruler->widest($this->texts())
            : max($this->read->widest($ruler), $ruler->widest(array_map(fn (Line $line) => $line->text, iterator_to_array($this->linesPutIn()))));
    }

    /**
     * Have whoever takes this over from a worker keep its text.
     */
    public function giveAway(): void
    {
        $this->read->giveAway();
        $this->source?->giveAway();
    }

    /**
     * Whether edits are refused. That is so while the file holds bytes its encoding cannot give
     * back; reading it again in an encoding that fits lifts it.
     */
    public function isReadOnly(): bool
    {
        return ! is_null($this->firstDamagedLine);
    }

    /**
     * The style of the first ending, or null when there is no ending at all.
     */
    public function endingStyle(): ?LineEnding
    {
        $style = $this->line(0)->ending->style();

        return $style === LineEnding::NONE ? null : $style;
    }

    /**
     * Whether endings of more than one style are in use.
     */
    public function isMixed(): bool
    {
        return count(array_filter($this->styles)) > 1;
    }

    /**
     * Give a line another text. It keeps its ending.
     */
    public function replace(int $index, string $text): void
    {
        $this->splice($index, 1, [new Line($text, $this->line($index)->ending)]);
    }

    /**
     * Give any number of lines another text at once. Each keeps its ending, and none may be emptied where endings
     * of more than one style are in use.
     *
     * @param  array<int, Line>  $lines  By their number, in rising order.
     */
    public function rewrite(array $lines): void
    {
        $this->refuseEditWhenReadOnly();

        foreach ($lines as $line) {
            $this->refuseUnlessOneLine($line->text);
        }

        $this->lines->put($lines);
    }

    /**
     * Put a new line before the one at an index, or after the last when the index is the count.
     */
    public function insert(int $index, string $text): void
    {
        if ($index === count($this)) {
            $last = $this->line($index - 1);
            $this->splice($index - 1, 1, [new Line($last->text, $this->newEnding()), new Line($text)]);

            return;
        }

        $this->splice($index, 0, [new Line($text, $this->newEnding())]);
    }

    /**
     * Take a line out with its ending. When it was the last, the line above it becomes the last and
     * loses its own ending. Deleting the only line leaves an empty file.
     */
    public function delete(int $index): void
    {
        $this->line($index);

        match (true) {
            count($this) === 1 => $this->splice(0, 1, [new Line('')]),
            $index === count($this) - 1 => $this->splice($index - 1, 2, [new Line($this->line($index - 1)->text)]),
            default => $this->splice($index, 1, []),
        };
    }

    /**
     * Put other lines in the place of a stretch of lines, with the endings they carry. Every line
     * but the last of the document must have an ending afterwards, and the last must have none.
     *
     * Every edit goes through here. An ending in or beside the stretch may change, as `settled()`
     * says, so that the document is read back from its bytes as the same lines.
     *
     * @param  list<Line>  $lines
     */
    public function splice(int $from, int $count, array $lines): void
    {
        $this->refuseEditWhenReadOnly();

        $total = count($this);
        $end = $from + $count;

        if ($from < 0 || $count < 0 || $end > $total) {
            throw $this->noLine($from < 0 ? $from : $end - 1);
        }

        foreach ($lines as $line) {
            $this->refuseUnlessOneLine($line->text);
        }

        $last = $lines === [] ? $this->lines->line($from - 1) : $lines[array_key_last($lines)];
        $withoutEnding = count(array_filter($lines, fn (Line $line) => $line->ending === LineEnding::NONE));
        $followsTheLast = $count === 0 && $from === $total && $lines !== [];
        $fits = $end < $total
            ? $withoutEnding === 0
            : ! $followsTheLast && $last?->ending === LineEnding::NONE && $withoutEnding <= 1;

        if (! $fits) {
            throw new InvalidArgumentException('Every line but the last has an ending, and the last has none.');
        }

        [$from, $count, $lines] = $this->settled($from, $count, $lines);

        foreach ($this->lines->slice($from, $count) as $line) {
            $this->countEnding($line, -1);
        }

        foreach ($lines as $line) {
            $this->countEnding($line, 1);
        }

        $this->lines->splice($from, $count, $lines);
    }

    /**
     * What putting lines in the place of a stretch really comes to. A CR directly above an empty
     * line that ends in LF or CR LF would be read back together with that ending, as one. One of
     * the two then changes to the style new lines get here: the lower when that is CR, else the
     * upper. That can put another line in the same place, above or below, so it goes on from there.
     *
     * @param  list<Line>  $lines
     * @return array{int, int, list<Line>} The stretch, longer when lines beside it change, and what
     *                                     goes in its place. A line that stays as it is stays the
     *                                     same object.
     */
    public function settled(int $from, int $count, array $lines): array
    {
        $style = $this->newEnding();
        $end = $from + $count;

        if ($style === LineEnding::MACINTOSH) {
            $above = $this->lines->line($from - 1);

            foreach ($lines as $index => $line) {
                if ($this->runTogether($above, $line)) {
                    $lines[$index] = new Line('', $style);
                }

                $above = $lines[$index];
            }

            while ($this->runTogether($above, $this->lines->line($end))) {
                $lines[] = $above = new Line('', $style);
                $end++;
            }

            return [$from, $end - $from, $lines];
        }

        $below = $this->lines->line($end);

        for ($index = count($lines) - 1; $index >= 0; $index--) {
            if ($this->runTogether($lines[$index], $below)) {
                $lines[$index] = new Line($lines[$index]->text, $style);
            }

            $below = $lines[$index];
        }

        $changed = [];

        while ($this->runTogether($this->lines->line($from - 1), $below)) {
            $changed[] = $below = new Line($this->line($from - 1)->text, $style);
            $from--;
        }

        return [$from, $end - $from, [...array_reverse($changed), ...$lines]];
    }

    /**
     * Whether the endings of two lines, one directly above the other, would be read as one.
     */
    private function runTogether(?Line $above, ?Line $below): bool
    {
        return $above?->ending === LineEnding::MACINTOSH
            && $below?->text === ''
            && ($below->ending === LineEnding::UNIX || $below->ending === LineEnding::WINDOWS);
    }

    /**
     * The ending a new line gets.
     */
    private function newEnding(): LineEnding
    {
        return $this->endingStyle() ?? LineEnding::UNIX;
    }

    /**
     * Write the document in another encoding from now on. A byte order mark belongs to the encoding
     * it was read with: a new encoding has one only where a file cannot do without, in UTF-16.
     */
    public function useEncoding(Encoding $encoding): void
    {
        $this->refuseEditWhenReadOnly();

        $this->hasByteOrderMark = $this->hasMarkIn($encoding);
        $this->encoding = $encoding;
    }

    /**
     * Write the document as another file is written: in its encoding, and with a byte order mark when that
     * has one. It is for a text that has no file yet, and so no encoding of its own.
     */
    public function writeLike(self $other): void
    {
        $this->refuseEditWhenReadOnly();

        [$this->encoding, $this->hasByteOrderMark] = [$other->encoding, $other->hasByteOrderMark];
    }

    /**
     * The document as the bytes of a file.
     *
     * @param  Encoding|null  $encoding  An encoding to write it in instead of its own, which it keeps.
     *
     * @throws UnwritableText when the encoding cannot hold every character
     */
    public function toBytes(?Encoding $encoding = null): string
    {
        $encoding ??= $this->encoding;

        if (! is_null($this->source)) {
            return $encoding === $this->encoding
                ? $this->source->read(0, $this->source->length())
                : throw ReadOnlyDocument::damagedAt($this->firstDamagedLine, $this->encoding);
        }

        return implode('', iterator_to_array($this->pieces($encoding), false));
    }

    /**
     * The same a piece at a time, so that a long text need not be in memory as a whole. Whether the encoding can
     * hold it is known before the first.
     *
     * @return iterable<string>
     *
     * @throws UnwritableText when the encoding cannot hold every character
     */
    public function pieces(?Encoding $encoding = null): iterable
    {
        $encoding ??= $this->encoding;

        if (! is_null($this->source)) {
            return [$this->toBytes($encoding)];
        }

        foreach ($encoding === Encoding::UTF_8 ? [] : $this->lines->pieces() as $piece) {
            if (! $encoding->holds($piece)) {
                throw new UnwritableText($encoding, $this->unwritableCharacters($encoding));
            }
        }

        return (function () use ($encoding): iterable {
            yield $this->hasMarkIn($encoding) ? $encoding->byteOrderMark() : '';

            foreach ($this->lines->pieces() as $piece) {
                yield $encoding->encode($piece);
            }
        })();
    }

    /**
     * Whether another document comes to the very same bytes.
     */
    public function hasBytesOf(self $other): bool
    {
        [$mine, $theirs] = ['', ''];
        $others = (static fn () => yield from $other->pieces())();

        foreach ($this->pieces() as $piece) {
            $mine .= $piece;

            while (strlen($theirs) < strlen($mine) && $others->valid()) {
                $theirs .= $others->current();
                $others->next();
            }

            $length = min(strlen($mine), strlen($theirs));

            if (strncmp($mine, $theirs, $length) !== 0 || $length < strlen($mine)) {
                return false;
            }

            [$mine, $theirs] = ['', substr($theirs, $length)];
        }

        while ($theirs === '' && $others->valid()) {
            $theirs = $others->current();
            $others->next();
        }

        return $theirs === '';
    }

    /**
     * How long the text was when it was read, in bytes of UTF-8.
     */
    public function lengthRead(): int
    {
        return $this->read->length();
    }

    private function hasMarkIn(Encoding $encoding): bool
    {
        return $encoding === $this->encoding ? $this->hasByteOrderMark : $encoding->isUtf16();
    }

    /**
     * Every character an encoding cannot hold, each once, in the order they are met.
     *
     * @return list<UnwritableCharacter>
     */
    private function unwritableCharacters(Encoding $encoding): array
    {
        $found = [];

        foreach ($this->texts() as $text) {
            $index = ($index ?? -1) + 1;

            if ($encoding->holds($text)) {
                continue;
            }

            $position = 0;

            foreach (mb_str_split($text, 1, 'UTF-8') as $character) {
                if (! isset($found[$character]) && ! $encoding->holds($character)) {
                    $found[$character] = new UnwritableCharacter($character, $index, $position);
                }

                $position += strlen($character);
            }
        }

        return array_values($found);
    }

    /**
     * UTF-8 text as lines, each with the ending found after it. The last has none, so text that
     * ends with an ending gives an empty last line.
     *
     * @return list<Line>
     */
    public static function split(string $text): array
    {
        $parts = preg_split('/(\r?\r\n|\n|\r)/', $text, flags: PREG_SPLIT_DELIM_CAPTURE);
        $lines = [];

        for ($part = 0; $part < count($parts); $part += 2) {
            $lines[] = new Line($parts[$part], LineEnding::from($parts[$part + 1] ?? ''));
        }

        return $lines;
    }

    /**
     * The first line that does not give back the bytes it was read from.
     *
     * @param  list<Line>  $lines
     */
    private static function findDamage(array $lines, string $body, Encoding $encoding): int
    {
        $at = 0;

        foreach ($lines as $index => $line) {
            $bytes = $encoding->encode($line->text.$line->ending->value);

            if (substr($body, $at, strlen($bytes)) !== $bytes) {
                return $index;
            }

            $at += strlen($bytes);
        }

        return count($lines) - 1;
    }

    private function countEnding(Line $line, int $change): void
    {
        if ($line->ending === LineEnding::NONE) {
            return;
        }

        $style = $line->ending->style()->value;
        $this->styles[$style] = ($this->styles[$style] ?? 0) + $change;
    }

    private function refuseEditWhenReadOnly(): void
    {
        if (! is_null($this->firstDamagedLine)) {
            throw ReadOnlyDocument::damagedAt($this->firstDamagedLine, $this->encoding);
        }
    }

    private function refuseUnlessOneLine(string $text): void
    {
        if (strpbrk($text, "\r\n") !== false) {
            throw new InvalidArgumentException('The text of a line cannot hold a line ending.');
        }

        if (! mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException('The text of a line must be UTF-8.');
        }
    }

    private function noLine(int $index): OutOfRangeException
    {
        return new OutOfRangeException("There is no line {$index} in a document of ".count($this).' lines.');
    }
}
