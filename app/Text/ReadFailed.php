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
}
