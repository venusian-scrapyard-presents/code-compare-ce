<?php

namespace App\Text\Keeping;

use App\Text\Encoding;
use App\Text\ReadFailed;

/**
 * The bytes of a file, some megabytes at a time. Each piece ends where a line ends, so that it can be decoded and
 * taken apart by itself. Only a line that is longer makes a piece longer.
 */
class FileText
{
    /** @var resource */
    private $file;

    /**
     * @throws ReadFailed
     */
    public function __construct(
        private readonly string $path,
        private readonly int $size = 8 << 20,
    ) {
        $this->file = @fopen($path, 'rb') ?: throw ReadFailed::notReadable($path);
    }

    /**
     * The first bytes of the file.
     */
    public function start(int $length): string
    {
        rewind($this->file);

        return $this->read($length);
    }

    /**
     * @return iterable<string> The bytes as they come, in pieces of one size but for the last.
     */
    public function blocks(): iterable
    {
        for (rewind($this->file); ($block = $this->read($this->size)) !== '';) {
            yield $block;
        }
    }

    /**
     * @param  int  $skip  How many bytes at the start are left out, such as those of a byte order mark.
     * @return iterable<string>
     */
    public function pieces(Encoding $encoding, int $skip = 0): iterable
    {
        $rest = '';

        foreach ($this->blocks() as $block) {
            [$block, $skip] = [substr($block, $skip), max(0, $skip - strlen($block))];
            $rest .= $block;
            $end = self::endOfLine($rest, $encoding);

            if ($end > 0) {
                yield substr($rest, 0, $end);

                $rest = substr($rest, $end);
            }
        }

        if ($rest !== '') {
            yield $rest;
        }
    }

    /**
     * Where the last line that surely ends in some bytes does so, or 0. After a CR that is the last byte there may
     * come a LF that belongs to it. In no encoding here but UTF-16 are these bytes a part of another character.
     */
    private static function endOfLine(string $bytes, Encoding $encoding): int
    {
        if ($encoding->isUtf16()) {
            $feed = $encoding === Encoding::UTF_16LE ? "\n\0" : "\0\n";

            for ($at = strrpos($bytes, $feed); $at !== false; $at = $at === 0 ? false : strrpos(substr($bytes, 0, $at + 1), $feed)) {
                if ($at % 2 === 0) {
                    return $at + 2;
                }
            }

            return 0;
        }

        $feed = strrpos($bytes, "\n");

        if ($feed !== false) {
            return $feed + 1;
        }

        $length = strlen(rtrim($bytes, "\r"));
        $return = $length > 0 ? strrpos(substr($bytes, 0, $length), "\r") : false;

        return $return === false ? 0 : $return + 1;
    }

    private function read(int $length): string
    {
        $bytes = @stream_get_contents($this->file, $length);

        return $bytes === false ? throw ReadFailed::notReadable($this->path) : $bytes;
    }

    public function __destruct()
    {
        is_resource($this->file) && fclose($this->file);
    }
}
