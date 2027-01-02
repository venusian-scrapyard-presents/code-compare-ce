<?php

namespace App\Text\Alignment;

use App\Text\Document;
use App\Text\Importance;
use App\Text\LineKey;
use App\Text\ReadFailed;
use Generator;

/**
 * What aligning knows of the lines of one side, worked out once for each line, in order and no further than an
 * aligner has asked with `reach()`. So the first rows of two long files are known before the last lines are read.
 *
 * A line's number stands for its key text: two lines match exactly when their numbers are equal. The numbers are
 * given by looking the key text itself up, so equal numbers always mean equal text.
 */
class Lines
{
    /** @var list<int> The number of each line's key text. */
    public private(set) array $ids = [];

    /** @var list<bool> Whether each line has an important character. */
    public private(set) array $important = [];

    /** @var list<int> What a match of each line is worth. */
    public private(set) array $weights = [];

    /** @var list<int> How many characters each line has. */
    public private(set) array $lengths = [];

    /** @var list<int> The weights of all lines before each line, added up, with one more entry for the end. */
    private array $weightBefore = [0];

    /** How many lines are worked out. */
    public private(set) int $reached = 0;

    /** @var Generator<string> The text of the lines that are not. */
    private readonly Generator $rest;

    /**
     * @param  Document|list<string>  $source
     * @param  int  $skip  How many lines at the start are left out. The line after them has the number 0 here.
     */
    private function __construct(
        private readonly Document|array $source,
        private readonly Importance $importance,
        private readonly KeyNumbers $numbers,
        private readonly int $skip,
        public readonly int $count,
    ) {
        // A static one: with a hold of this object it would keep the lists from being let go of.
        $this->rest = (static fn () => yield from $source instanceof Document ? $source->texts($skip) : array_slice($source, $skip))();
    }

    /**
     * @param  Document|list<string>  $texts  The raw text of each line.
     */
    public static function of(Document|array $texts, Importance $importance, KeyNumbers $numbers, int $skip = 0): self
    {
        return new self($texts, $importance, $numbers, $skip, count($texts) - $skip);
    }

    /**
     * The same lines without the first ones, with nothing worked out yet.
     */
    public function from(int $line, KeyNumbers $numbers): self
    {
        return new self($this->source, $this->importance, $numbers, $this->skip + $line, $this->count - $line);
    }

    /**
     * Have at least so many lines worked out, or all there are. Whoever holds a copy of one of the lists lets go of
     * it first, or it is copied as a whole.
     *
     * @throws ReadFailed when there is no memory for more
     */
    public function reach(int $end): void
    {
        $end = min($end, $this->count);

        while ($this->reached < $end) {
            $text = $this->rest->current();
            $key = LineKey::of($text, $this->importance);

            $this->ids[] = $this->numbers->of($key->text);
            $this->important[] = $key->isImportant;
            $this->weights[] = $key->weight;
            $this->lengths[] = mb_strlen($text, 'UTF-8');
            $this->weightBefore[] = $this->weightBefore[$this->reached] + $key->weight;
            $this->rest->next();

            if (++$this->reached % 65_536 === 0) {
                self::requireRoom();
            }
        }
    }

    /**
     * The raw text of some lines.
     *
     * @return list<string>
     */
    public function texts(int $from, int $count): array
    {
        return $this->source instanceof Document
            ? iterator_to_array($this->source->texts($this->skip + $from, $count), false)
            : array_slice($this->source, $this->skip + $from, $count);
    }

    /**
     * The weights of a stretch of lines, added up.
     */
    public function weight(int $from, int $count): int
    {
        return $this->weightBefore[$from + $count] - $this->weightBefore[$from];
    }

    /**
     * Stop while there is something left. Running out of memory would end the worker without a word.
     *
     * @param  int|null  $bytes  How much is about to be taken, or null for lists that grow as they are.
     */
    public static function requireRoom(?int $bytes = null): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        // The largest list doubles when it is full, and both are there while it is copied.
        if ($limit > 0 && (is_null($bytes) ? memory_get_usage() > 0.6 * $limit : memory_get_usage() + $bytes > 0.9 * $limit)) {
            throw ReadFailed::tooLarge();
        }
    }
}
