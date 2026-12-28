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

    /**
     * The file was to be kept as it is before the save replaced it, and could not be.
     */
    public static function backupNotWritten(string $path, string $folder): self
    {
        return new self("The file [{$path}] could not be saved: its backup could not be written in the folder [{$folder}].");
    }
}
