<?php

namespace App\Workspace;

use App\Text\LineEnding;
use App\Text\Side;

/**
 * What the bar above a side of a text comparison says of its file.
 */
readonly class TextFileInfo
{
    /**
     * @param  int|null  $modified  When the file was changed last, as a Unix time. Null when there is none.
     * @param  int|null  $size  In bytes, on disk.
     * @param  string  $format  The name of the file format its lines are read by.
     * @param  string  $ending  How its lines end. Empty when none does.
     * @param  bool  $isNew  Whether there is no file until the side is saved.
     */
    public function __construct(
        public ?int $modified = null,
        public ?int $size = null,
        public string $format = '',
        public string $encoding = '',
        public string $ending = '',
        public bool $isNew = false,
    ) {}

    public static function of(TextComparison $text, Side $side): self
    {
        if (is_null($text->editing) || $text->path($side) === '') {
            return new self;
        }

        $document = $text->editing->comparison->document($side);
        $stamp = $text->editing->file($side)->stamp;

        return new self(
            $stamp?->modified,
            $stamp?->size,
            'Everything Else',
            $document->encoding->title(),
            $document->isMixed() ? 'mixed' : match ($document->endingStyle()) {
                LineEnding::UNIX => 'UNIX',
                LineEnding::WINDOWS => 'DOS',
                LineEnding::MACINTOSH => 'Mac',
                default => '',
            },
            is_null($stamp),
        );
    }
}
