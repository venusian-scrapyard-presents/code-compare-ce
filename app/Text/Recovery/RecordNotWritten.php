<?php

namespace App\Text\Recovery;

use RuntimeException;

/**
 * A record of unsaved text could not be written. One that was written before is still there.
 */
class RecordNotWritten extends RuntimeException
{
    public static function in(string $folder): self
    {
        return new self("Nothing can be written in the folder for unsaved text, [{$folder}].");
    }
}
