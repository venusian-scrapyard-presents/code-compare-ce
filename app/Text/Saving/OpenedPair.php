<?php

namespace App\Text\Saving;

use App\Text\Comparison;
use App\Text\Document;
use App\Text\Encoding;
use App\Text\ReadFailed;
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

    public static function read(PairSource $source): self
    {
        $began = hrtime(true);
        [$left, $leftDocument, $leftError] = self::open($source->left, $source->leftEncoding);
        [$right, $rightDocument, $rightError] = self::open($source->right, $source->rightEncoding);
        $pair = is_null($leftDocument) || is_null($rightDocument) ? null : new TextPair(
            Comparison::of($leftDocument, $rightDocument, $source->settings),
            $left,
            $right,
            $source->state,
            $source->saves,
        );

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
