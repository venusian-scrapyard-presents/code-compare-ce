<?php

namespace App\Text;

use RuntimeException;

/**
 * A file could not be read. The message is the sentence to show.
 */
class ReadFailed extends RuntimeException
{
    public static function notFound(string $path): self
    {
        return new self("The file [{$path}] does not exist.");
    }

    public static function notAFile(string $path): self
    {
        return new self("[{$path}] is not a file.");
    }

    public static function notReadable(string $path): self
    {
        return new self("The file [{$path}] could not be opened.");
    }

    public static function noRoom(): self
    {
        return new self('The app\'s own copy of the text could not be written or read. Look whether the disk is full.');
    }

    public static function tooLarge(): self
    {
        return new self('The files have more lines than there is memory to align.');
    }
}
