<?php

namespace App\Text;

use LogicException;

/**
 * An edit was asked of a document that can only be read.
 */
class ReadOnlyDocument extends LogicException
{
    public static function damagedAt(int $line, Encoding $encoding): self
    {
        $number = $line + 1;

        return new self("The file cannot be edited: line {$number} holds bytes that are not {$encoding->value}.");
    }

    public static function placeNotWritable(string $path): self
    {
        return new self("The file [{$path}] cannot be edited: nothing can be saved where it is.");
    }

    public static function turnedOff(string $path): self
    {
        return new self("The file [{$path}] cannot be edited: editing is turned off for it.");
    }
}
