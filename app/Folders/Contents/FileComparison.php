<?php

namespace App\Folders\Contents;

use App\Folders\ContentResult;
use App\Text\Comparison;
use App\Text\ComparisonResult;
use App\Text\Document;
use App\Text\ReadFailed;
use App\Text\Settings;
use Generator;

/**
 * Compares the contents of two files by one method, reading them here and now.
 *
 * It notes the size and time of both files when it is made and looks again once it has an answer, so
 * that an answer about files that changed meanwhile is never given.
 */
class FileComparison
{
    private readonly ?FileStamp $leftStamp;

    private readonly ?FileStamp $rightStamp;

    /**
     * @param  Settings  $settings  How a rules-based comparison aligns and judges text.
     * @param  bool  $followLinks  Whether a link stands for the file it leads to. It is not opened otherwise.
     * @param  int  $textLimit  The most bytes of a file that a rules-based comparison takes as text.
     * @param  int  $lineLimit  The most lines of both files together that it takes as text, as `LineCount`
     *                          counts them. Memory goes by lines: a worker needs about half a kilobyte for each.
     * @param  int  $blockSize  How many bytes of each file are held at a time while bytes are compared.
     */
    public function __construct(
        private readonly string $left,
        private readonly string $right,
        private readonly Method $method,
        private readonly Settings $settings = new Settings,
        private readonly bool $followLinks = false,
        private readonly int $textLimit = 50 * 1024 * 1024,
        private readonly int $lineLimit = 1_000_000,
        private readonly int $blockSize = 64 * 1024,
    ) {
        $this->leftStamp = FileStamp::of($left, $followLinks);
        $this->rightStamp = FileStamp::of($right, $followLinks);
    }

    public function compare(): Outcome
    {
        return $this->confirm($this->decide());
    }

    /**
     * Read the files and compare them, without looking whether they changed meanwhile.
     */
    public function decide(): Outcome
    {
        try {
            $this->refuseUnlessFile($this->left, $this->leftStamp);
            $this->refuseUnlessFile($this->right, $this->rightStamp);

            return match ($this->method) {
                Method::CRC => $this->ofBytes($this->checksumsAreEqual(...)),
                Method::BINARY => $this->ofBytes($this->bytesAreEqual(...)),
                Method::RULES => $this->byRules(),
            };
        } catch (ReadFailed $e) {
            return Outcome::failed($e->getMessage());
        }
    }

    /**
     * Look at both files again, and give the outcome back only if neither has changed since this
     * comparison was made.
     */
    public function confirm(Outcome $outcome): Outcome
    {
        $isUnchanged = $this->leftStamp == FileStamp::of($this->left, $this->followLinks)
            && $this->rightStamp == FileStamp::of($this->right, $this->followLinks);

        return $isUnchanged ? $outcome : Outcome::changed();
    }

    /**
     * Files of different sizes differ without being read.
     *
     * @param  callable(): bool  $areEqual
     */
    private function ofBytes(callable $areEqual): Outcome
    {
        return Outcome::found($this->sizesAreEqual() && $areEqual() ? ContentResult::BINARY_SAME : ContentResult::BINARY_DIFFERENT);
    }

    private function byRules(): Outcome
    {
        if ($this->sizesAreEqual() && $this->bytesAreEqual()) {
            return Outcome::found(ContentResult::BINARY_SAME);
        }

        if (max($this->leftStamp->size, $this->rightStamp->size) > $this->textLimit) {
            return Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::TOO_LARGE);
        }

        $lines = LineCount::of($this->blocks($this->left, $this->leftStamp))
            + LineCount::of($this->blocks($this->right, $this->rightStamp));

        if ($lines > $this->lineLimit) {
            return Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::TOO_MANY_LINES);
        }

        $left = Document::read($this->left);
        $right = Document::read($this->right);

        if ($left->isBinary || $right->isBinary) {
            return Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::NOT_TEXT);
        }

        $result = Comparison::of($left, $right, $this->settings)->result();

        // Bytes without a character all read alike, so the text cannot show that they differ.
        if ($result !== ComparisonResult::IMPORTANT_DIFFERENCES && ($left->isReadOnly() || $right->isReadOnly())) {
            return Outcome::found(ContentResult::BINARY_DIFFERENT, Fallback::NOT_DECODABLE);
        }

        return Outcome::found(match ($result) {
            ComparisonResult::SAME => ContentResult::RULES_SAME,
            ComparisonResult::UNIMPORTANT_DIFFERENCES => ContentResult::UNIMPORTANT_DIFFERENCES,
            ComparisonResult::IMPORTANT_DIFFERENCES => ContentResult::IMPORTANT_DIFFERENCES,
        });
    }

    private function sizesAreEqual(): bool
    {
        return $this->leftStamp->size === $this->rightStamp->size;
    }

    private function checksumsAreEqual(): bool
    {
        return $this->checksum($this->left, $this->leftStamp) === $this->checksum($this->right, $this->rightStamp);
    }

    private function checksum(string $path, FileStamp $stamp): string
    {
        $checksum = hash_init('crc32b');

        foreach ($this->blocks($path, $stamp) as $block) {
            hash_update($checksum, $block);
        }

        return hash_final($checksum);
    }

    /**
     * Compare block by block, up to the first difference.
     */
    private function bytesAreEqual(): bool
    {
        $right = $this->blocks($this->right, $this->rightStamp);

        foreach ($this->blocks($this->left, $this->leftStamp) as $block) {
            if ($block !== $right->current()) {
                return false;
            }

            $right->next();
        }

        return ! $right->valid();
    }

    /**
     * The bytes of a file, one full block after another. A file that ends before its size says is
     * not taken as read.
     *
     * @return Generator<int, string>
     *
     * @throws ReadFailed
     */
    private function blocks(string $path, FileStamp $stamp): Generator
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            throw ReadFailed::notReadable($path);
        }

        try {
            $read = 0;

            while (($block = $this->block($file, $path)) !== '') {
                $read += strlen($block);

                yield $block;
            }

            if ($read < $stamp->size) {
                throw $this->brokenOff($path);
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * The next block, shorter than the others only at the end of the file, where it may be empty.
     *
     * @param  resource  $file
     */
    private function block($file, string $path): string
    {
        $block = '';

        while (strlen($block) < $this->blockSize && ! feof($file)) {
            $bytes = @fread($file, $this->blockSize - strlen($block));

            if ($bytes === false) {
                throw $this->brokenOff($path);
            }

            $block .= $bytes;
        }

        return $block;
    }

    private function brokenOff(string $path): ReadFailed
    {
        return new ReadFailed("The file [{$path}] could not be read to its end.");
    }

    /**
     * Refuse what is not a regular file before it is opened: opening a pipe or a device may never end.
     */
    private function refuseUnlessFile(string $path, ?FileStamp $stamp): void
    {
        if (is_null($stamp)) {
            throw ReadFailed::notFound($path);
        }

        if (! $stamp->isFile) {
            throw ReadFailed::notAFile($path);
        }
    }
}
