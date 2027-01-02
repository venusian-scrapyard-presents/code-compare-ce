<?php

namespace App\Text\Saving;

use App\Text\Comparison;
use App\Text\Document;
use App\Text\Encoding;
use App\Text\ReadFailed;
use App\Text\RowRuns;
use App\Text\Side;

/**
 * What came of opening two files side by side: the pair, or why a side could not be read. It is plain
 * data, so a worker can make it and hand it over.
 *
 * A side with an empty path has no file, such as the other side of a file that is in one folder only.
 * It is compared as an empty text.
 */
readonly class OpenedPair
{
    /**
     * @param  TextPair|null  $pair  Null when a side could not be read.
     * @param  string|null  $leftError  Why the left file could not be read, as a sentence to show.
     * @param  float  $seconds  How long reading and comparing took.
     */
    public function __construct(
        public ?TextPair $pair,
        public ?string $leftError = null,
        public ?string $rightError = null,
        public float $seconds = 0.0,
    ) {}

    /**
     * @param  (callable(TextPair|null, RowRuns): void)|null  $tell  Hears of rows while the others are still being found:
     *                                                            first the pair with no row in it, and then the
     *                                                            rows that came since. Short files are done before.
     * @param  float  $every  The time between two of those, in seconds.
     */
    public static function read(PairSource $source, ?callable $tell = null, float $every = 0.2): self
    {
        $began = hrtime(true);
        [$left, $leftDocument, $leftError] = self::open($source->left, $source->leftEncoding);
        [$right, $rightDocument, $rightError] = self::open($source->right, $source->rightEncoding);
        if (is_null($leftDocument) || is_null($rightDocument)) {
            return new self(null, $leftError, $rightError, (hrtime(true) - $began) / 1e9);
        }

        $comparison = new Comparison($leftDocument, $rightDocument, $source->settings);
        $pair = new TextPair($comparison, $left, $right, $source->state, $source->saves);
        $told = 0;
        $toldAt = $began;

        foreach ($comparison->build() as $count) {
            if (! is_null($tell) && (hrtime(true) - $toldAt) / 1e9 >= $every) {
                $tell($told > 0 ? null : new TextPair(new Comparison($leftDocument, $rightDocument, $source->settings), $left, $right), $comparison->runs()->from($told));
                [$told, $toldAt] = [$count, hrtime(true)];
            }
        }

        return new self($pair, $leftError, $rightError, (hrtime(true) - $began) / 1e9);
    }

    public function error(Side $side): ?string
    {
        return $side === Side::LEFT ? $this->leftError : $this->rightError;
    }

    /**
     * @return array{TextFile, ?Document, ?string}
     */
    private static function open(string $path, ?Encoding $encoding): array
    {
        if ($path === '') {
            return [new TextFile('', null), Document::fromBytes(''), null];
        }

        // The stamp comes first: a file written while it is read then counts as changed.
        $file = new TextFile($path, FileStamp::of($path), $encoding);

        try {
            return [$file, Document::read($path, $encoding), null];
        } catch (ReadFailed $failure) {
            return [$file, null, $failure->getMessage()];
        }
    }
}
