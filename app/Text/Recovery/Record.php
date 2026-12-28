<?php

namespace App\Text\Recovery;

use App\Text\Document;
use App\Text\Editing\EditableComparison;
use App\Text\Encoding;
use App\Text\LineEnding;
use App\Text\Saving\FileStamp;
use App\Text\Side;
use JsonException;

/**
 * The unsaved text of one side of a comparison at one moment, with what is needed to offer it again and
 * to save it as the side would have been saved.
 *
 * As bytes it is a line with a checksum of what follows, a line that describes the text, and the text
 * itself in UTF-8. A person can so take the text out of it with any editor.
 */
readonly class Record
{
    /**
     * @param  string  $path  Where a save puts the text. Empty when the side has no place yet.
     * @param  string  $otherPath  The path on the other side, which may be empty too.
     * @param  LineEnding|null  $ending  The style of new lines, or null when no line has an ending. The
     *                                   lines have their own in the text.
     * @param  FileStamp|null  $stamp  The file on disk that was edited, or null when there was none.
     * @param  int  $writtenAt  As a Unix time.
     */
    public function __construct(
        public Side $side,
        public string $path,
        public string $otherPath,
        public Encoding $encoding,
        public bool $hasByteOrderMark,
        public ?LineEnding $ending,
        public ?FileStamp $stamp,
        public int $writtenAt,
        public string $text,
    ) {}

    /**
     * A side as it is now.
     */
    public static function of(EditableComparison $editing, Side $side, int $writtenAt): self
    {
        $document = $editing->comparison->document($side);

        return new self(
            $side,
            $editing->path($side),
            $editing->path($side->other()),
            $document->encoding,
            $document->hasByteOrderMark,
            $document->endingStyle(),
            $editing->file($side)->stamp,
            $writtenAt,
            $document->text(),
        );
    }

    /**
     * @throws UnreadableRecord
     */
    public static function fromBytes(string $bytes): self
    {
        [$first, $about, $text] = [...explode("\n", $bytes, 3), '', ''];

        if ($first !== self::firstLine($about, $text)) {
            throw UnreadableRecord::notWhole();
        }

        try {
            $about = json_decode($about, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw UnreadableRecord::notWhole();
        }

        $side = array_find(Side::cases(), fn (Side $side) => $side->name === ($about['side'] ?? null));
        $encoding = Encoding::tryFrom($about['encoding'] ?? '');

        if (is_null($side) || is_null($encoding)) {
            throw UnreadableRecord::notWhole();
        }

        return new self(
            $side,
            rawurldecode($about['path']),
            rawurldecode($about['otherPath']),
            $encoding,
            $about['byteOrderMark'],
            array_find(LineEnding::cases(), fn (LineEnding $ending) => $ending->name === $about['ending']),
            is_null($about['size']) ? null : FileStamp::remembered($about['size'], $about['modified']),
            $about['writtenAt'],
            $text,
        );
    }

    public function toBytes(): string
    {
        $about = json_encode([
            'side' => $this->side->name,
            'path' => self::inJson($this->path),
            'otherPath' => self::inJson($this->otherPath),
            'encoding' => $this->encoding->value,
            'byteOrderMark' => $this->hasByteOrderMark,
            'ending' => $this->ending?->name,
            'size' => $this->stamp?->size,
            'modified' => $this->stamp?->modified,
            'writtenAt' => $this->writtenAt,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return self::firstLine($about, $this->text)."\n{$about}\n{$this->text}";
    }

    /**
     * The text as a document that is written as the side would have been.
     */
    public function document(): Document
    {
        return Document::ofText($this->text, $this->encoding, $this->hasByteOrderMark);
    }

    private static function firstLine(string $about, string $text): string
    {
        $checksum = hash_init('xxh128');
        hash_update($checksum, "{$about}\n");
        hash_update($checksum, $text);

        return 'codecompare-unsaved-text-1 '.hash_final($checksum);
    }

    /**
     * A path is any bytes to the system, and JSON holds only UTF-8.
     */
    private static function inJson(string $path): string
    {
        return str_replace('%2F', '/', rawurlencode($path));
    }
}
