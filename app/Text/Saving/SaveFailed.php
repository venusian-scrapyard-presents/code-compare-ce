<?php

namespace App\Text\Saving;

use RuntimeException;

/**
 * A file could not be saved, and what was at the path is still there. The message is the sentence
 * to show; another path may work.
 */
class SaveFailed extends RuntimeException
{
    public static function notWritable(string $path): self
    {
        return new self("The file [{$path}] could not be saved: nothing can be written there.");
    }

    public static function notAFile(string $path): self
    {
        return new self("[{$path}] is not a file.");
    }
}
